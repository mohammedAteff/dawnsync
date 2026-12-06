<?php
namespace App\Scheduling;
use App\Domains\Notifications\Outbox;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Tick
{
    public static function healthy(object $state): bool
    {
        return !$state->tick_token && $state->heartbeat && strtotime($state->heartbeat)>=now()->timestamp-max(180,config('dawn.precision')*180);
    }

    public function cycle(): void
    {
        $token=(string)Str::uuid();
        DB::table('service_state')->update(['tick_started_at'=>now(),'tick_token'=>$token]);
        $this->run();
        app(WarmUps::class)->drain();
        app(Outbox::class)->drain();
        if (\Illuminate\Support\Facades\Cache::add('dawn-prune-hour',true,now()->addHour())) {
            try { self::prune(); }
            catch (\Throwable $e) {
                \Illuminate\Support\Facades\Cache::forget('dawn-prune-hour');
                throw $e;
            }
        }
        DB::transaction(function () use ($token) {
            $state = DB::table('service_state')->lockForUpdate()->first();
            if ($state->tick_token!==$token) return;
            $late = $state->heartbeat && strtotime($state->heartbeat) < now()->timestamp - max(180,config('dawn.precision')*180);
            DB::table('service_state')->update(['heartbeat'=>now(),'tick_token'=>null,'recovered_at'=>$late?now():$state->recovered_at]);
            if ($late || !$state->heartbeat) {
                foreach (User::where('admin',true)->where('suspended',false)->limit(10)->get() as $owner)
                    Outbox::event($owner,'service',$late?'Scheduler recovered after a heartbeat gap.':'First scheduler tick completed.','heartbeat-'.now()->timestamp.'-'.$owner->id);
            }
        },3);
    }

    public static function prune(): void
    {
        $cutoff=now()->subDays(DB::table('service_state')->value('retention_days'));
        foreach ([['jobs','finished_at'],['outbox','finished_at'],['audit','at'],['usage_snapshots','observed_at'],['telegram_updates','received_at']] as [$table,$field]) {
            $ids=DB::table($table)->where($field,'<',$cutoff)->orderBy('id')->limit(500)->pluck('id');
            DB::table($table)->whereIn('id',$ids)->delete();
        }
        DB::table('confirmations')->where('expires_at','<',now())->limit(500)->delete();
        DB::table('plan_receipts')->where('expires_at','<',now())->limit(500)->delete();
        DB::table('telegram_bindings')->whereNull('confirmed_at')->where('expires_at','<',now())->limit(500)->delete();
    }

    public function run(): void
    {
        $due = DB::table('schedules')->where('status','active')->where('next_at','<=',now())->orderBy('next_at')->limit(64)->get(['id','user_id']);
        $counts = [];
        foreach ($due as $item) {
            $counts[$item->user_id] = 1 + ($counts[$item->user_id] ?? 0);
            if ($counts[$item->user_id] <= 8) $this->record($item->id);
        }
    }

    public function record(int $id, ?User $manual = null, ?int $version = null, ?string $intent = null): ?int
    {
        return DB::transaction(function () use ($id,$manual,$version,$intent) {
            $state = DB::table('service_state')->lockForUpdate()->first();
            if ($state->claims_paused || $state->maintenance) { if ($manual) abort(409,'New work paused.'); return null; }
            $s = DB::table('schedules')->where('id',$id)->lockForUpdate()->first();
            if ($manual) abort_unless($s && $s->user_id===$manual->id,404);
            if (!$s || $s->status!=='active' || $s->version!==$s->approved_version || (!$manual && (!$s->next_at || $s->next_at > now()->toDateTimeString()))) {
                if ($manual) abort(409,'Current approval required.');
                return null;
            }
            if ($manual) abort_unless($version===$s->version && Str::isUuid($intent),409);
            $user = User::whereKey($s->user_id)->lockForUpdate()->firstOrFail();
            $account = DB::table('accounts')->where(['id'=>$s->account_id,'user_id'=>$user->id])->lockForUpdate()->firstOrFail();
            if ($user->suspended || $account->paused) { if ($manual) abort(409); return null; }
            $at = $manual ? now()->toDateTimeString() : $s->next_at;
            $key = $id.'/'.$s->version.'/'.($manual ? 'manual/'.$intent : $at);
            $existing=DB::table('jobs')->where('occurrence',$key)->value('id');
            if ($existing) return $existing;
            $missed = !$manual && strtotime($at) < now()->timestamp - max(900,config('dawn.precision')*60);
            $rule=Planner::summary($s);
            $codex=($rule['operation']??'notification')==='codex';
            if ($codex && (!$s->enrollment || $s->enrollment!==$account->codex_profile)) {
                if ($manual) abort(409,'Review the current subscription in Accounts.');
                DB::table('schedules')->where('id',$id)->update(['status'=>'pending approval','approved_version'=>null]);
                return null;
            }
            $queued=$codex && !$missed;
            $occ=$codex && !$manual ? Calendar::next($rule,new \DateTimeImmutable($at.' UTC -1 second')) : null;
            $result = $missed ? 'Warm-up time missed after downtime.' : ($queued?'Waiting to send the Codex request.':'Warm-up notification posted to dashboard.');
            $job = DB::table('jobs')->insertGetId(['schedule_id'=>$id,'enrollment'=>$s->enrollment,'account_id'=>$account->id,'version'=>$s->version,'occurrence'=>$key,'scheduled_at'=>$at,
                'operation'=>$codex?'codex':'notification','wake_at'=>$occ ? $occ['wake']->format('Y-m-d H:i:s'):null,
                'started_at'=>$queued || $missed?null:now(),'finished_at'=>$queued?null:now(),'attempts'=>$queued || $missed?0:1,'status'=>$missed?'missed':($queued?'queued':'completed'),'result'=>$result]);
            if (!$queued) Outbox::event($user,$missed?'attention':'reminder',$account->nickname.' · Job #'.$job.' · '.$result,'job-'.$job,$s);
            if ($missed) Outbox::operatorAlert('missed','A due warm-up was missed. Review scheduler health and missed jobs.');
            if (!$manual) {
                $next = Calendar::next(Planner::summary($s),now()->toDateTimeImmutable());
                DB::table('schedules')->where('id',$id)->update(['next_at'=>$next ? $next['at']->format('Y-m-d H:i:s') : null,'change_number'=>$s->change_number+($next?0:1),'status'=>$next?'active':'finished']);
            }
            return $job;
        },3);
    }
}
