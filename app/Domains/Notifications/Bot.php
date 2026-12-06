<?php
namespace App\Domains\Notifications;
use App\Models\User;
use App\Scheduling\Planner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class Bot
{
    private const CATALOG = ['start'=>'read','help'=>'read','status'=>'read','accounts'=>'read','jobs'=>'read','next'=>'read','last'=>'read','errors'=>'read','health'=>'read','pause'=>'controls','resume'=>'controls','confirm'=>'controls','stats'=>'admin'];

    public function __invoke(Request $r)
    {
        $secret = Telegram::webhookSecret();
        abort_unless($secret && hash_equals($secret,(string)$r->header('X-Telegram-Bot-Api-Secret-Token')),403);
        $this->handleUpdate($r->all());
        return response()->noContent();
    }

    public function handleUpdate(array $update): void
    {
        $id=$update['update_id']??null;
        $callback=$update['callback_query']??null;
        $expectedBinding=null;
        $m=$update['message']??null;
        if (is_array($callback)) {
            if (!preg_match('~^d(\d+):(/(?:[a-z]+)(?: [a-z0-9.]+)?)$~D',(string)($callback['data']??''),$parts)) return;
            $expectedBinding=(int)$parts[1];
            $m=['chat'=>$callback['message']['chat']??[],'from'=>$callback['from']??[],'text'=>$parts[2]];
        }
        if (!is_int($id) || $id<0 || !is_array($m) || ($m['chat']['type']??'')!=='private' ||
            !is_int($sender=$m['from']['id']??null) || $sender<=0 || $sender!==($m['chat']['id']??null) || ($m['from']['is_bot']??false)) return;
        $message=$m['text']??''; if (!is_string($message) || strlen($message)>256) return;
        [$command,$arg]=array_pad(explode(' ',trim($message),2),2,'');
        $cmd=str_starts_with($command,'/') ? substr($command,1) : '';
        $replyKey=DB::transaction(function () use ($id,$sender,$cmd,$arg,$expectedBinding) {
            if (!DB::table('telegram_updates')->insertOrIgnore(['id'=>$id,'received_at'=>now()])) return;
            if (!RateLimiter::attempt('telegram-'.$sender,20,fn()=>true,60)) return;
            if ($expectedBinding===null && $cmd==='start' && preg_match('/^[a-f0-9]{32}$/D',$arg)) {
                $binding=DB::table('telegram_bindings')->where('code_hash',hash('sha256',$arg))->where('expires_at','>',now())->whereNull('sender')->lockForUpdate()->first();
                if ($binding && !DB::table('telegram_bindings')->where('sender',$sender)->exists() && User::whereKey($binding->user_id)->where('suspended',false)->exists())
                    DB::table('telegram_bindings')->where('id',$binding->id)->update(['sender'=>$sender,'chat'=>$sender,'code_hash'=>null]);
                return;
            }
            $b=DB::table('telegram_bindings')->where(['sender'=>$sender,'chat'=>$sender])->whereNotNull('confirmed_at')->lockForUpdate()->first();
            if (!$b || ($expectedBinding!==null && (int)$b->id!==$expectedBinding)) return;
            $u=User::whereKey($b->user_id)->where('suspended',false)->lockForUpdate()->first();
            if (!$u) return;
            $reads = Outbox::enabled($u,'commands');
            $controls = Outbox::enabled($u,'controls');
            if (!$reads && !$controls) return;
            $catalog=array_filter(self::CATALOG,fn($role,$name)=>match($role){
                'admin'=>$u->admin && $reads,'controls'=>$controls,default=>$reads || in_array($name,['start','help'],true)
            },ARRAY_FILTER_USE_BOTH);
            $text = !isset($catalog[$cmd]) ? 'Command unavailable. Use /help.' : match($cmd) {
                'help','start'=>'Your commands: /'.implode(' /',array_keys($catalog)),
                'pause','resume','confirm'=>$this->control($u,$b,$cmd,$arg,$expectedBinding!==null),
                'stats'=>'Users: '.User::count().' · Schedules: '.DB::table('schedules')->count().' · Jobs: '.DB::table('jobs')->count(),
                default=>$this->read($u,$cmd),
            };
            $category = ($catalog[$cmd]??null)==='admin' ? 'admin_reply' :
                ((($catalog[$cmd]??null)==='controls' || !$reads) ? 'controls' : 'commands');
            $buttons=[];
            $digest=null;
            $button=fn($label,$command)=>['text'=>$label,'callback_data'=>'d'.$b->id.':/'.$command];
            if (in_array($cmd,['pause','resume'],true) && isset($catalog[$cmd])) {
                if (preg_match('~/confirm ([a-f0-9]{24})$~',$text,$match)) {
                    $digest=hash('sha256',$match[1]);
                    $buttons[] = [$button('Confirm '.$cmd,'confirm '.$match[1])];
                } elseif ($arg==='' || str_starts_with($text,'Schedule changed')) {
                    $choices=DB::table('schedules as s')->join('accounts as a','a.id','=','s.account_id')
                        ->where('s.user_id',$u->id)->where('a.user_id',$u->id)->where('s.status',$cmd==='pause'?'active':'paused')
                        ->where('a.paused',false)->orderBy('s.id')->limit(12)->get(['s.id','s.version','a.nickname']);
                    $text=($arg!==''?'Schedule changed. ':'').($choices->isEmpty()?'No eligible schedules.':'Choose a schedule to '.$cmd.'.');
                    foreach ($choices as $choice) $buttons[]=[$button('#'.$choice->id.' · '.$choice->nickname,$cmd.' '.$choice->id.'.'.$choice->version)];
                }
            }
            if (in_array($cmd,['help','start'],true)) {
                $labels=['status'=>'Status','accounts'=>'Accounts','next'=>'Next warm-up','last'=>'Last run','jobs'=>'Jobs',
                    'errors'=>'Errors','health'=>'Health','pause'=>'Pause schedule','resume'=>'Resume schedule','stats'=>'Operator stats'];
                $items=[];
                foreach ($labels as $name=>$label) if (isset($catalog[$name])) $items[]=$button($label,$name);
                $buttons=array_chunk($items,2);
            } else $buttons[]=[$button('Main menu','help')];
            $key='update-'.$id;
            if (($catalog[$cmd]??null)==='read' && !in_array($cmd,['start','help'],true)) $key.='/'.$cmd;
            Outbox::event($u,$category,$text,$key,null,$buttons,$digest);
            return $key;
        },3);
        if (isset($callback['id'])) Telegram::call('answerCallbackQuery',['callback_query_id'=>$callback['id']]);
        if ($replyKey && DB::table('telegram_installation')->value('transport')==='webhook') app(Outbox::class)->drain($replyKey);
    }
    private function control(User $u, object $b, string $cmd, string $arg, bool $callback): string
    {
        if (DB::table('service_state')->value('maintenance')) return 'Maintenance in progress. Try again later.';
        if ($cmd==='confirm') {
            $q=DB::table('confirmations')->where(['digest'=>hash('sha256',$arg),'binding_id'=>$b->id])->whereNotNull('activated_at')->where('expires_at','>',now());
            $c=(clone $q)->lockForUpdate()->first();
            if (!$c || !$q->delete()) return 'Confirmation expired or already used.';
            try { Planner::change($u,$c->schedule_id,$c->version,$c->action); } catch (HttpExceptionInterface) { return 'Schedule changed. Reopen the dashboard.'; }
            return 'Schedule #'.$c->schedule_id.' updated.';
        }
        if ($arg==='') return '';
        [$id,$version]=array_pad(explode('.',$arg,2),2,null);
        $s=ctype_digit($id)?DB::table('schedules as s')->join('accounts as a','a.id','=','s.account_id')
            ->where(['s.id'=>$id,'s.user_id'=>$u->id,'a.user_id'=>$u->id,'a.paused'=>false,
                's.status'=>$cmd==='pause'?'active':'paused'])->lockForUpdate()->first(['s.*','a.nickname']):null;
        if (!$s || ($callback && (string)$s->version!==$version)) return 'Schedule changed. Choose again.';
        $token=bin2hex(random_bytes(12));
        DB::table('confirmations')->insert(['digest'=>hash('sha256',$token),'binding_id'=>$b->id,'schedule_id'=>$s->id,'version'=>$s->version,'action'=>$cmd,'expires_at'=>now()->addDay()]);
        return "To $cmd $s->nickname · schedule #$s->id (version $s->version) within five minutes, send /confirm $token";
    }
    public function read(User $u,string $cmd): string
    {
        $s=DB::table('schedules')->where('user_id',$u->id);
        $jobs=DB::table('jobs as j')->join('accounts as a','a.id','=','j.account_id')->where('a.user_id',$u->id);
        $local=fn($utc)=>\Illuminate\Support\Carbon::parse($utc,'UTC')->setTimezone($u->timezone)->format('Y-m-d H:i T');
        if ($cmd==='health') {
            $state=DB::table('service_state')->first();
            return 'Last start · '.($state->tick_started_at?$local($state->tick_started_at):'awaiting cron').
                '. Last completed · '.($state->heartbeat?$local($state->heartbeat):'awaiting completion').'.';
        }
        if ($cmd==='accounts') return DB::table('accounts')->where('user_id',$u->id)->orderBy('id')->limit(12)->get()->map(fn($a)=>$a->nickname.' · '.($a->paused?'paused':($a->codex_profile?'subscription connected':'manual record')))->implode("\n") ?: 'No accounts.';
        if (in_array($cmd,['next','status'])) {
            $next=$s->where('status','active')->orderBy('next_at')->first();
            $line=$next ? 'Next warm-up #'.$next->id.' · '.$local($next->next_at) : 'No active warm-up.';
            return $cmd==='status' ? $line."\n".$this->read($u,'last') : $line;
        }
        if ($cmd==='errors') $jobs->whereIn('j.status',['failed','blocked','missed','uncertain','authorization required']);
        return $jobs->orderByDesc('j.id')->limit($cmd==='last'?1:10)->get(['j.*','a.nickname'])->map(fn($j)=>'#'.$j->id.' '.$j->nickname.' · '.$local($j->scheduled_at).' · '.$j->result)->implode("\n") ?: 'No matching jobs.';
    }
}
