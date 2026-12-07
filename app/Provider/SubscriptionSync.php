<?php

namespace App\Provider;

use App\Models\User;
use Illuminate\Support\Facades\{Cache, Crypt, DB, File, Log};
use App\Domains\Notifications\Outbox;
use App\Scheduling\WarmUps;
use Illuminate\Support\Str;
use Throwable;

final class SubscriptionSync
{
    public function __construct(private CodexSession $session, private CodexClient $client) {}

    public function signIn(): void
    {
        DB::table('codex_signins')->where('expires_at','<=',now())->delete();
        $pending = DB::transaction(function () {
            $row = DB::table('codex_signins')->where('state','queued')->orderBy('expires_at')->lockForUpdate()->first();
            if (!$row) return null;
            if (!User::whereKey($row->user_id)->where('suspended',false)->lockForUpdate()->first()
                || !DB::table('accounts')->where(['id'=>$row->account_id,'user_id'=>$row->user_id])->whereNull('codex_profile')->lockForUpdate()->first()) {
                DB::table('codex_signins')->where('profile',$row->profile)->delete();
                return null;
            }
            DB::table('codex_signins')->where('profile',$row->profile)->update(['state'=>'starting']);
            return $row;
        }, 3);
        if (!$pending) return;
        $request = fn()=>DB::table('codex_signins')->where(['profile'=>$pending->profile,'user_id'=>$pending->user_id,
            'account_id'=>$pending->account_id])->where('expires_at','>',now());
        $saved = false;
        try {
            [$identity, $limits] = $this->session->inspect($pending->profile,
                fn($code)=>$request()->update(['state'=>'waiting','code'=>Crypt::encryptString($code)]),
                fn()=>$request()->exists());
            $saved = DB::transaction(function () use ($pending,$request,$identity,$limits) {
                $request()->lockForUpdate()->firstOrFail();
                $account = $this->owner($pending);
                abort_if($account->codex_profile,409);
                if (SubscriptionIdentity::duplicate($account->user_id,$account->id,$identity)) {
                    $request()->update(['state'=>'duplicate','code'=>null]);
                    return false;
                }
                DB::table('accounts')->where('id',$account->id)->update(['codex_profile'=>$pending->profile]);
                $this->record($account->id,$identity,$limits);
                $request()->delete();
                return true;
            }, 3);
        } catch (Throwable) {
            $request()->update(['state'=>'failed','code'=>null]);
        } finally {
            if (!$saved) File::deleteDirectory($this->client->directory($pending->profile));
        }
    }

    private function owner(object $row): object
    {
        User::whereKey($row->user_id)->where('suspended',false)->lockForUpdate()->firstOrFail();
        return DB::table('accounts')->where(['user_id'=>$row->user_id,'id'=>$row->account_id])->lockForUpdate()->firstOrFail();
    }

    public function refresh(): void
    {
        $accounts = DB::table('accounts as a')->join('users as u','u.id','=','a.user_id')
            ->where('u.suspended',false)->whereNotNull('a.codex_profile')->where('a.paused',false)
            ->where(fn($q)=>$q->whereNull('usage_due')->orWhere('usage_due','<=',now()))
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('jobs as j')->whereColumn('j.account_id','a.id')
                ->where('j.operation','codex')->whereIn('j.status',['queued','running']))
            ->orderBy('usage_due')->orderBy('a.id')->limit(50)->get(['a.id as account_id','a.user_id','a.codex_profile']);
        $deadline = microtime(true)+35;
        foreach ($accounts as $row) {
            if (microtime(true)>$deadline) break;
            Cache::lock('codex-profile-'.$row->codex_profile,90)->get(function () use ($row) {
                $profile = $row->codex_profile;
                $identity = $limits = null;
                $issue = 'refresh failed';
                if (!DB::table('accounts')->where(['id'=>$row->account_id,'user_id'=>$row->user_id,
                    'codex_profile'=>$profile,'paused'=>false])->where(fn($q)=>$q->whereNull('usage_due')
                        ->orWhere('usage_due','<=',now()))->exists()) return;
                try {
                    [$identity,$limits] = $this->session->inspect($profile);
                } catch (SignInRequired) {
                    $issue = 'sign-in required';
                } catch (Throwable $error) {
                    // Never log provider output, paths, command lines or exception messages.
                    Log::notice('Usage inspection interrupted', ['reason'=>match (true) {
                        $error instanceof \Symfony\Component\Process\Exception\ProcessTimedOutException => 'timeout',
                        $error instanceof CodexStartupFailed, $error instanceof \Symfony\Component\Process\Exception\ProcessStartFailedException => 'startup',
                        $error instanceof \JsonException => 'invalid_response',
                        $error->getMessage() === 'Codex exited' => 'early_exit',
                        $error->getMessage() === 'Codex request failed' => 'request_error',
                        default => 'inspection_error',
                    }]);
                }
                $auto = DB::transaction(function () use ($row,$profile,$identity,$limits,$issue) {
                    if (!User::whereKey($row->user_id)->where('suspended',false)->lockForUpdate()->first()) return;
                    $account = DB::table('accounts')->where(['id'=>$row->account_id,'user_id'=>$row->user_id])->lockForUpdate()->first();
                    if (!$account || $account->codex_profile !== $profile || $account->paused) return;
                    if ($identity && (($account->codex_identity && strcasecmp($account->codex_identity,$identity['email']) !== 0)
                        || (!$account->subscription_key && SubscriptionIdentity::duplicate($account->user_id,$account->id,$identity)))) {
                        $this->record($account->id,null,null,'sign-in required');
                        return false;
                    }
                    return $this->record($account->id,$identity,$limits,$issue) && $account->auto_warmup;
                }, 3);
                if ($auto) app(WarmUps::class)->onReset($row->account_id,$row->user_id,$profile);
            });
        }
    }

    private function record(int $id, ?array $identity, ?array $limits, string $failure = 'refresh failed'): bool
    {
        $account = DB::table('accounts')->find($id);
        $snapshot = UsageWindows::snapshot($id,$limits);
        // Only a valid identity can clear a confirmed sign-in failure.
        $auth = !$identity && ($failure === 'sign-in required' || $account->sync_issue === 'sign-in required');
        $failures = $snapshot || $auth ? 0 : min(3, $account->usage_failures + 1);
        $issue = $auth ? 'sign-in required' : ($failures >= 3 ? 'usage delayed' : null);
        $changes = [
            'usage_due'=>now()->startOfMinute()->addMinutes($issue ? 5 : 1),
            'usage_status'=>$issue ?? ($snapshot ? 'current' : 'retrying'),
            'usage_failures'=>$failures,
            'sync_issue'=>$issue,
        ];
        if ($identity) {
            $changes['subscription_key'] = $account->subscription_key ?: SubscriptionIdentity::key($identity);
            $changes['codex_identity'] = mb_substr($identity['email'],0,255);
            if (!empty($identity['planType'])) $changes['plan'] = mb_substr(ucfirst($identity['planType']),0,80);
        }
        DB::table('accounts')->where('id',$id)->update($changes);
        if ($issue && $issue !== $account->sync_issue && $account->codex_profile) {
            $prefix = $auth ? 'sync-auth-' : 'sync-delay-';
            $recent = !$auth && DB::table('outbox')->where('account_id',$id)
                ->where('event_key','like',$prefix.'%')->where('status','<>','cancelled')
                ->where('available_at','>=',now()->subHour())->exists();
            if (!$recent) {
                $message = $auth ? 'Reconnect ChatGPT in Accounts.'
                    : 'Usage has not updated after several checks. DawnSync will keep trying automatically.';
                Outbox::event(User::findOrFail($account->user_id),'attention',"$account->nickname · $message",
                    $prefix.Str::uuid(),accountId:$id);
            }
        }
        if (!$snapshot) return false;

        $previous = DB::table('usage_snapshots')->where(['account_id'=>$id,'source'=>'codex'])->latest('id')->first();
        // Keep changes and hourly checkpoints without accumulating identical minute-by-minute rows.
        $same = $previous && $account->usage_status !== 'queued'
            && substr($previous->observed_at,0,13) === now()->format('Y-m-d H');
        foreach (['credits','short_remaining','weekly_remaining','short_minutes','weekly_minutes','short_reset','weekly_reset'] as $field) {
            if (!$same || (string)($snapshot[$field] ?? '') !== (string)$previous->$field) {
                $same = false;
                break;
            }
        }
        if ($same) {
            DB::table('usage_snapshots')->where('id',$previous->id)->update(['observed_at'=>now()]);
            return true;
        }
        DB::table('usage_snapshots')->insert($snapshot);
        if ($previous && Outbox::option($account,'usage')) {
            foreach (['short'=>'Session','weekly'=>'Weekly'] as $prefix=>$label) {
                $field = $prefix.'_remaining';
                if (!isset($snapshot[$field],$previous->$field)) continue;
                $remaining = $snapshot[$field];
                $reset = $prefix.'_reset';
                $rolled = isset($snapshot[$reset],$previous->$reset)
                    && $previous->$reset <= now()->toDateTimeString() && $snapshot[$reset]->isFuture();
                $event = match (true) {
                    $remaining === 0 && $previous->$field > 0 => 'limit reached',
                    $rolled => 'window reset',
                    $remaining <= 10 && $previous->$field > 10 => 'quota low',
                    default => null,
                };
                if ($event) Outbox::event(User::findOrFail($account->user_id),'usage',
                    "$account->nickname · $label $event · $remaining% remaining.",'usage-'.Str::uuid(),accountId:$id);
            }
        }
        return true;
    }
}
