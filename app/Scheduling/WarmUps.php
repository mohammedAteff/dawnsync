<?php

namespace App\Scheduling;

use App\Domains\Notifications\Outbox;
use App\Models\User;
use App\Provider\CodexClient;
use App\Provider\UsageWindows;
use Illuminate\Support\Facades\DB;

final class WarmUps
{
    public function __construct(private CodexClient $client) {}

    public static function intent(object $account): string
    {
        return encrypt(['id'=>(string)\Illuminate\Support\Str::uuid(),'user'=>$account->user_id,
            'account'=>$account->id,'expires'=>now()->addHour()->timestamp,'enrollment'=>$account->codex_profile]);
    }

    public function manual(User $user,int $account,string $intent): int
    {
        return DB::transaction(function () use ($user,$account,$intent) {
            $state=DB::table('service_state')->lockForUpdate()->first();
            abort_if(User::whereKey($user->id)->lockForUpdate()->firstOrFail()->suspended,403);
            $a=DB::table('accounts')->where(['id'=>$account,'user_id'=>$user->id])->lockForUpdate()->firstOrFail();
            try { $review=decrypt($intent); }
            catch (\Illuminate\Contracts\Encryption\DecryptException) { $review=null; }
            if (($review['user']??null)!==$user->id || ($review['account']??null)!==$account) {
                throw \Illuminate\Validation\ValidationException::withMessages(['intent'=>'Review the current account before sending a warm-up.']);
            }
            $key="codex/$account/".$review['id'];
            $existing=DB::table('jobs')->where('occurrence',$key)->value('id');
            if ($existing) return $existing;
            if (($review['expires']??0)<=now()->timestamp) {
                throw \Illuminate\Validation\ValidationException::withMessages(['intent'=>'This form expired. Review the account and use the new form.']);
            }
            if (!$a->codex_profile || $a->codex_profile!==$review['enrollment']) {
                throw \Illuminate\Validation\ValidationException::withMessages(['intent'=>'The subscription changed. Review the current account before sending.']);
            }
            abort_if($state->maintenance || $state->claims_paused || $a->paused,409,'New work paused.');
            if ($a->sync_issue === 'sign-in required' || DB::table('jobs')->where(['account_id'=>$account,'operation'=>'codex'])
                ->whereIn('status',['queued','running'])->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['intent'=>'Check this account’s connection and pending warm-ups before sending another.']);
            }
            return DB::table('jobs')->insertGetId(['account_id'=>$account,'enrollment'=>$a->codex_profile,'version'=>0,'occurrence'=>$key,
                'scheduled_at'=>now(),'operation'=>'codex','status'=>'queued','result'=>'Waiting to send the Codex request.']);
        },3);
    }

    /** The caller holds the profile lock from the usage read through dispatch. */
    public function onReset(int $id, int $owner, string $profile): void
    {
        $job = DB::transaction(function () use ($id,$owner,$profile) {
            $state = DB::table('service_state')->lockForUpdate()->first();
            if ($state->maintenance || $state->claims_paused) return null;
            if (!User::whereKey($owner)->where('suspended',false)->lockForUpdate()->first()) return null;
            $account = DB::table('accounts')->where(['id'=>$id,'user_id'=>$owner,'codex_profile'=>$profile])
                ->lockForUpdate()->first();
            if (!$account || !($key = $this->eligibleReset($account))) return null;
            if (DB::table('jobs')->where('occurrence',$key)->exists()) return null;

            return DB::table('jobs')->insertGetId(['account_id'=>$id,'enrollment'=>$profile,
                'occurrence'=>$key,'version'=>0,'scheduled_at'=>now(),'operation'=>'codex',
                'status'=>'queued','result'=>'Waiting for a reset warm-up.']);
        },3);
        if ($job) $this->send($job);
    }

    private function eligibleReset(object $account, ?int $except = null): ?string
    {
        $snapshot = DB::table('usage_snapshots')->where(['account_id'=>$account->id,'source'=>'codex'])
            ->latest('id')->first();
        $key = UsageWindows::occurrence($account,$snapshot);
        if (!$key) return null;
        $busy = DB::table('jobs')->where(['account_id'=>$account->id,'operation'=>'codex'])
            ->when($except,fn($q)=>$q->where('id','<>',$except))
            ->where(fn($q)=>$q->whereIn('status',['queued','running'])
                ->orWhere(fn($r)=>$r->whereIn('status',['completed','uncertain'])
                    ->where('finished_at','>',now()->subHour())))->exists();
        if ($busy) return null;
        $plans = DB::table('schedules')->where(['user_id'=>$account->user_id,'account_id'=>$account->id,
            'status'=>'active','enrollment'=>$account->codex_profile])->whereColumn('approved_version','version')
            ->where('next_at','<=',now()->addMinute())->exists();
        return $plans ? null : $key;
    }

    public function drain(): void
    {
        DB::table('jobs')->where(['operation'=>'codex','status'=>'running'])->where('started_at','<',now()->subMinutes(2))
            ->limit(32)->update(['status'=>'uncertain','result'=>'Worker interrupted. Check before sending another request.','finished_at'=>now()]);
        $due=DB::table('jobs')->where(['operation'=>'codex','status'=>'queued'])->orderBy('scheduled_at')->orderBy('id')->limit(8)->pluck('id');
        $deadline=microtime(true)+35;
        foreach ($due as $id) {
            if (microtime(true)>=$deadline) break;
            $profile = DB::table('jobs')->where('id',$id)->value('enrollment');
            \Illuminate\Support\Facades\Cache::lock('codex-profile-'.$profile,90)->get(fn()=>$this->send($id));
        }
    }

    public function send(int $id): void
    {
        $claim=DB::transaction(function () use ($id) {
            $state=DB::table('service_state')->lockForUpdate()->first();
            $job=DB::table('jobs')->where(['id'=>$id,'operation'=>'codex','status'=>'queued'])->lockForUpdate()->first();
            if (!$job || $state->maintenance || $state->claims_paused) return null;
            $a=DB::table('accounts')->where('id',$job->account_id)->lockForUpdate()->first();
            $u=$a? User::whereKey($a->user_id)->lockForUpdate()->first():null;
            $schedule=$job->schedule_id ? DB::table('schedules')->where('id',$job->schedule_id)->lockForUpdate()->first():null;
            $valid=$u && !$u->suspended && !$a->paused && $job->enrollment && $a->codex_profile===$job->enrollment;
            if ($valid && $a->sync_issue === 'sign-in required') {
                DB::table('jobs')->where('id',$id)->update(['status'=>'blocked','finished_at'=>now(),
                    'result'=>'Reconnect ChatGPT before sending a warm-up.']);
                return;
            }
            if ($valid && str_starts_with($job->occurrence,'reset/') && $this->eligibleReset($a,$id) !== $job->occurrence) {
                DB::table('jobs')->where('id',$id)->update(['status'=>'skipped','finished_at'=>now(),
                    'result'=>'The reset window or account settings changed.']);
                return null;
            }
            if ($job->version>0) $valid=$valid && $schedule && $schedule->user_id===$u->id && $schedule->account_id===$a->id &&
                $schedule->enrollment===$job->enrollment && $schedule->approved_version===$job->version && $schedule->version===$job->version && in_array($schedule->status,['active','finished'],true);
            $late=strtotime($job->scheduled_at)<now()->timestamp-max(900,config('dawn.precision')*60);
            if (!$valid || $late) {
                DB::table('jobs')->where('id',$id)->update(['status'=>$valid?'missed':'blocked','finished_at'=>now(),
                    'result'=>$valid?'Warm-up time passed before dispatch.':'Account or schedule is no longer approved.']);
                return null;
            }
            // The state lock serializes claims. The unique pair reserves the instant through uncertain outcomes.
            $target=$job->schedule_id && !str_contains($job->occurrence,'/manual/') ? $job->scheduled_at : null;
            if ($target) {
                $shared=DB::table('jobs')->where(['enrollment'=>$job->enrollment,'dispatch_target'=>$target])->value('id');
                if ($shared) {
                    DB::table('jobs')->where('id',$id)->update(['status'=>'skipped','finished_at'=>now(),
                        'result'=>"Shared scheduled occurrence with job #$shared. See its receipt."]);
                    return null;
                }
            }
            DB::table('jobs')->where('id',$id)->update(['dispatch_target'=>$target,'status'=>'running','started_at'=>now(),'attempts'=>1,'result'=>'Awaiting Codex response.']);
            if (DB::table('personal_bots')->where('user_id',$u->id)->exists()) {
                Outbox::event($u,'started',"$a->nickname · Warm-up #$id started.",'started-'.$id,accountId:$a->id);
            }
            return [$a,$job->wake_at];
        },3);
        if (!$claim) return;
        [$account,$wake]=$claim;
        [$status,$message,$brief]=$this->client->warm($account->codex_profile,$wake,function () use ($id) {
            DB::table('jobs')->where(['id'=>$id,'status'=>'running'])->update(['cli_started_at'=>now()]);
        });
        DB::transaction(function () use ($id,$account,$status,$message,$brief) {
            $changed=DB::table('jobs')->where(['id'=>$id,'status'=>'running'])->update(['status'=>$status,'result'=>$message,'brief'=>$brief,'finished_at'=>now()]);
            if ($changed && ($owner=User::find($account->user_id))) {
                DB::table('accounts')->where(['id'=>$account->id,'user_id'=>$owner->id,'codex_profile'=>$account->codex_profile])
                    ->update(['usage_due'=>now()]);
                Outbox::event($owner,$status==='completed'?'reminder':'attention',"$account->nickname · Warm-up #$id · $message",'codex-'.$id,accountId:$account->id);
            }
        },3);
    }
}
