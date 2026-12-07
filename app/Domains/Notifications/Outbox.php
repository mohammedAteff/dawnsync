<?php
namespace App\Domains\Notifications;
use App\Models\User;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

final class Outbox
{
    public static function event(User $user, string $category, string $text, string $key, ?object $schedule=null, array $buttons=[], ?string $digest=null, ?int $accountId=null): void
    {
        if ($user->suspended) return;
        $binding = DB::table('telegram_bindings')->where('user_id',$user->id)->whereNotNull('confirmed_at')->first();
        $accountId ??= $schedule->account_id ?? null;
        if (!$binding || !self::permitted($user,$binding,$category,$accountId)) return;
        $stamp = Clock::telegram(now(), $user);
        DB::table('outbox')->insertOrIgnore(['binding_id'=>$binding->id,'account_id'=>$accountId,'schedule_id'=>$schedule?->id,'version'=>$schedule?->version,
            'change_number'=>$category==='schedule'?$schedule?->change_number:null,'category'=>$category,'event_key'=>$key,'message'=>"$stamp\n".mb_substr($text,0,3800),'available_at'=>now(),'status'=>'queued',
            'keyboard'=>$buttons?json_encode(['inline_keyboard'=>$buttons],JSON_THROW_ON_ERROR):null,'confirmation_digest'=>$digest]);
    }
    public static function permitted(User $user,object $binding,string $category,?int $accountId): bool
    {
        if (!$binding->bot_scope) return self::enabled($user,$category);
        if (!DB::table('personal_bots')->where(['id'=>$binding->bot_scope,'user_id'=>$user->id,'enabled'=>true])->exists()) return false;
        if (!$accountId) return in_array($category,['commands','controls','test','service'],true);
        $account = DB::table('accounts')->where(['id'=>$accountId,'user_id'=>$user->id])->first(['telegram_options']);
        return $account && self::option($account,$category);
    }

    public static function option(object $account,string $key): bool
    {
        $options = json_decode($account->telegram_options ?? '{}',true);
        return $options[$key] ?? in_array($key,['commands','reminder','attention','schedule'],true);
    }

    public static function enabled(User $u,string $category): bool
    {
        if ($category === 'admin_reply') return $u->admin && self::enabled($u,'commands');
        return (bool) ($u->preferences[$category] ?? ($category!=='controls'));
    }

    public static function operatorAlert(string $event, string $message): void
    {
        foreach (User::where('admin',true)->where('suspended',false)->limit(10)->get() as $owner) {
            self::event($owner,'service',$message,'operator-'.$owner->id.'-'.$event.'-'.now()->format('Y-m-d-H'));
        }
    }

    public function drain(?string $eventKey=null): void
    {
        DB::transaction(function () use ($eventKey) {
            $expired = DB::table('outbox')->where('status','sending')->where('available_at','<=',now())
                ->when($eventKey,fn($q)=>$q->where('event_key',$eventKey))
                ->orderBy('id')->limit(20)->lockForUpdate()->pluck('id');
            if ($expired->isEmpty()) return;
            DB::table('outbox')->whereIn('id',$expired)->update(['status'=>'uncertain','finished_at'=>now()]);
            DB::table('delivery_attempts')->whereIn('outbox_id',$expired)->whereNull('finished_at')
                ->update(['outcome'=>'uncertain','finished_at'=>now()]);
            self::operatorAlert('lease','A delivery was interrupted. Review uncertain deliveries in Administration.');
        },3);
        if (!Telegram::webhookUrl()) return;
        $end = microtime(true)+8;
        for ($n=0; $n<6 && microtime(true)<$end; $n++) {
            $claim = DB::transaction(function () use ($eventKey) {
                $row = DB::table('outbox')->where('status','queued')->where('available_at','<=',now())
                    ->when($eventKey,fn($q)=>$q->where('event_key',$eventKey))->orderBy('id')->lockForUpdate()->first();
                if (!$row) return null;
                $binding = DB::table('telegram_bindings')->where('id',$row->binding_id)->whereNotNull('confirmed_at')->lockForUpdate()->first();
                $u = $binding ? User::whereKey($binding->user_id)->lockForUpdate()->first() : null;
                $token = $binding ? Telegram::forBinding($binding) : null;
                $valid = $token && $u && !$u->suspended && self::permitted($u,$binding,$row->category,$row->account_id);
                if ($valid && preg_match('~^sync-(delay|auth)-~',$row->event_key,$match)) {
                    $valid = DB::table('accounts')->where(['id'=>$row->account_id,'user_id'=>$u->id,
                        'sync_issue'=>$match[1] === 'auth' ? 'sign-in required' : 'usage delayed'])
                        ->whereNotNull('codex_profile')->where('paused',false)->exists();
                }
                if ($valid && preg_match('~^codex-(\d+)$~D',$row->event_key,$match)) {
                    $valid=DB::table('jobs as j')->join('accounts as a','a.id','=','j.account_id')
                        ->where(['j.id'=>$match[1],'a.user_id'=>$u->id])->exists();
                }
                if ($valid && ($row->schedule_id || $row->category==='schedule')) {
                    $subject=DB::table('schedules as s')->join('accounts as a','a.id','=','s.account_id')
                        ->where(['s.id'=>$row->schedule_id,'s.user_id'=>$u->id,'a.user_id'=>$u->id,'s.version'=>$row->version]);
                    if ($row->category==='schedule') {
                        $change=$subject->where('s.change_number',$row->change_number)->first(['a.nickname','s.status']);
                        $valid=(bool)$change;
                        if ($change) $row->message=Clock::telegram(now(), $u)."\n$change->nickname · Schedule #$row->schedule_id $change->status.";
                    } else {
                        $valid=$subject->where(['s.approved_version'=>$row->version,'a.paused'=>false])->whereIn('s.status',['active','finished'])->exists();
                    }
                }
                if (!$valid) {
                    DB::table('outbox')->where('id',$row->id)->update(['status'=>'cancelled','finished_at'=>now()]);
                    return false;
                }
                if (preg_match('~^update-\d+/(status|accounts|jobs|next|last|errors|health)$~D',$row->event_key,$match)) {
                    $row->message=Clock::telegram(now(), $u)."\n".mb_substr(app(Bot::class)->read($u,$match[1]),0,3800);
                }
                DB::table('outbox')->where('id',$row->id)->update(['status'=>'sending','attempts'=>$row->attempts+1,'available_at'=>now()->addSeconds(45)]);
                DB::table('delivery_attempts')->insert(['outbox_id'=>$row->id,'number'=>$row->attempts+1,'started_at'=>now()]);
                return [$row,$binding->chat,$token];
            },3);
            if ($claim===null) break;
            if ($claim===false) continue;
            [$row,$chat,$token]=$claim;
            $result=['status'=>'uncertain','finished_at'=>now()];
            try {
                $payload=['chat_id'=>$chat,'text'=>$row->message];
                if ($row->keyboard) $payload['reply_markup']=json_decode($row->keyboard,true,flags:JSON_THROW_ON_ERROR);
                $response=Http::asJson()->withoutRedirecting()->connectTimeout(2)->timeout(4)
                    ->post('https://api.telegram.org/bot'.$token.'/sendMessage',$payload);
                if ($response->successful() && $response->json('ok')===true && is_int($response->json('result.message_id')) && (string)$response->json('result.chat.id')===(string)$chat) $result['status']='delivered';
                elseif ($response->status()===429 && $response->json('ok')===false && $row->attempts+1<3) {
                    $delay=max(5,(int)$response->json('parameters.retry_after'),2**($row->attempts+1));
                    $result=$delay>86400 ? ['status'=>'failed','finished_at'=>now()] : ['status'=>'queued','available_at'=>now()->addSeconds($delay),'finished_at'=>null];
                } elseif ($response->clientError() && $response->json('ok')===false) $result['status']='failed';
            } catch (Throwable) { /* A transport exception can contain the bot URL. Keep only the outcome. */ }
            DB::transaction(function () use ($row,$result) {
                $changed = DB::table('outbox')->where(['id'=>$row->id,'status'=>'sending'])->update($result);
                if ($changed && $row->confirmation_digest && $result['status']==='delivered') {
                    DB::table('telegram_bindings')->where(['id'=>$row->binding_id,'warm_digest'=>$row->confirmation_digest])
                        ->whereNotNull('warm_intent')->update(['warm_expires'=>now()->addMinutes(5)]);
                    DB::table('confirmations')->where(['digest'=>$row->confirmation_digest,'binding_id'=>$row->binding_id])
                        ->whereNull('activated_at')->where('expires_at','>',now())->update(['activated_at'=>now(),'expires_at'=>now()->addMinutes(5)]);
                }
                if ($changed) DB::table('delivery_attempts')->where(['outbox_id'=>$row->id,'number'=>$row->attempts+1])
                    ->update(['outcome'=>$result['status']==='queued'?'rate limited':$result['status'],'finished_at'=>now()]);
                if ($changed && $row->category !== 'service' && in_array($result['status'],['failed','uncertain'],true)) {
                    self::operatorAlert('delivery','Telegram needs attention. Review delivery outcomes in Administration.');
                }
            },3);
        }
    }
}
