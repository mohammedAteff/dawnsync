<?php

namespace App\Provider;

use App\Models\User;
use Illuminate\Support\Facades\{Cache, Crypt, DB, File};
use Illuminate\Support\Carbon;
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
            DB::transaction(function () use ($pending,$request,$identity,$limits) {
                $request()->lockForUpdate()->firstOrFail();
                $account = $this->owner($pending);
                abort_if($account->codex_profile,409);
                DB::table('accounts')->where('id',$account->id)->update(['codex_profile'=>$pending->profile]);
                $this->record($account->id,$identity,$limits);
                $request()->delete();
            }, 3);
            $saved = true;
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
            ->orderBy('usage_due')->limit(6)->get(['a.id as account_id','a.user_id','a.codex_profile']);
        $deadline = microtime(true)+35;
        foreach ($accounts as $row) {
            if (microtime(true)>$deadline) break;
            Cache::lock('codex-profile-'.$row->codex_profile,90)->get(function () use ($row) {
                $profile = $row->codex_profile;
                $identity = $limits = null;
                try {
                    [$identity,$limits] = $this->session->inspect($profile);
                } catch (Throwable) {
                    // Provider errors may contain account data. Only persist a safe status.
                }
                DB::transaction(function () use ($row,$profile,$identity,$limits) {
                    if (!User::whereKey($row->user_id)->where('suspended',false)->lockForUpdate()->first()) return;
                    $account = DB::table('accounts')->where(['id'=>$row->account_id,'user_id'=>$row->user_id])->lockForUpdate()->first();
                    if (!$account || $account->codex_profile !== $profile || $account->paused) return;
                    $this->record($account->id,$identity,$limits);
                }, 3);
            });
        }
    }

    private function record(int $id, ?array $identity, ?array $limits): void
    {
        $snapshot = ['account_id'=>$id,'source'=>'codex','observed_at'=>now()];
        foreach (['primary'=>'short','secondary'=>'weekly'] as $key=>$prefix) {
            $window = $limits[$key] ?? [];
            $used = $window['usedPercent'] ?? null;
            if (!is_numeric($used) || $used<0 || $used>100) continue;
            $snapshot[$prefix.'_remaining'] = 100-(int)round($used);
            $snapshot[$prefix.'_minutes'] = $window['windowDurationMins'] ?? null;
            $snapshot[$prefix.'_reset'] = isset($window['resetsAt']) ? Carbon::createFromTimestampUTC($window['resetsAt']) : null;
        }
        $available = isset($snapshot['short_remaining']) || isset($snapshot['weekly_remaining']);
        if ($available) {
            $previous = DB::table('usage_snapshots')->where(['account_id'=>$id,'source'=>'codex'])->latest('id')->first();
            DB::table('usage_snapshots')->insert($snapshot);
            $account = DB::table('accounts')->find($id);
            if ($previous && \App\Domains\Notifications\Outbox::option($account,'usage')) {
                foreach (['short','weekly'] as $prefix) {
                    $field = $prefix.'_remaining';
                    if (!isset($snapshot[$field],$previous->$field)) continue;
                    $remaining = $snapshot[$field];
                    if (($remaining<=10 && $previous->$field>10) || ($remaining>$previous->$field && $remaining>=90)) {
                        \App\Domains\Notifications\Outbox::event(User::findOrFail($account->user_id),'usage',
                            "$account->nickname · $prefix window · $remaining% remaining.",'usage-'.\Illuminate\Support\Str::uuid(),accountId:$id);
                    }
                }
            }
        }
        $changes = ['usage_due'=>now()->addMinutes($available ? 15 : 5),
            'usage_status'=>$available ? 'current' : ($identity ? 'limits unavailable' : 'refresh failed')];
        if ($identity) {
            $changes['codex_identity'] = mb_substr($identity['email'],0,255);
            if (!empty($identity['planType'])) $changes['plan'] = mb_substr(ucfirst($identity['planType']),0,80);
        }
        DB::table('accounts')->where('id',$id)->update($changes);
    }
}
