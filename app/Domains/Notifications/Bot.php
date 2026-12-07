<?php
namespace App\Domains\Notifications;
use App\Models\User;
use App\Support\Clock;
use App\Scheduling\Planner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class Bot
{
    private const CATALOG = ['start'=>'read','help'=>'read','status'=>'read','accounts'=>'read','jobs'=>'read','next'=>'read','last'=>'read','errors'=>'read','health'=>'read','pause'=>'controls','resume'=>'controls','confirm'=>'controls','stats'=>'admin'];

    public const LABELS = [
        'status'=>'Status','accounts'=>'Choose account','usage'=>'Usage & resets','next'=>'Next warm-up',
        'last'=>'Last result','jobs'=>'Recent runs','errors'=>'Recent errors','health'=>'Scheduler health',
        'warmup'=>'Send warm-up','pause'=>'Pause schedule','resume'=>'Resume schedule',
    ];
    public const DEFAULTS = ['status','accounts','usage','next','last','jobs','errors','health'];

    public function __invoke(Request $r, ?string $botId=null)
    {
        $bot = null;
        if ($botId !== null) {
            abort_unless(Telegram::webhookUrl(),403);
            $bot = DB::table('personal_bots')->where(['bot_id'=>$botId,'enabled'=>true])->first();
            abort_unless($bot,403);
            $secret = Telegram::personalSecret(\Illuminate\Support\Facades\Crypt::decryptString($bot->token));
        } else {
            $secret = Telegram::webhookSecret();
        }
        abort_unless($secret && hash_equals($secret,(string)$r->header('X-Telegram-Bot-Api-Secret-Token')),403);
        $this->handleUpdate($r->all(),$bot);
        return response()->noContent();
    }

    public function handleUpdate(array $update, ?object $bot=null): void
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
        $replyKey=DB::transaction(function () use ($id,$sender,$cmd,$arg,$expectedBinding,$bot) {
            $scope = $bot?->id ?? 0;
            if ($bot) {
                $current = DB::table('personal_bots')->where(['id'=>$scope,'user_id'=>$bot->user_id,'enabled'=>true])->lockForUpdate()->first();
                if (!$current || $current->token !== $bot->token) return;
                if (!DB::table('bot_updates')->insertOrIgnore(['bot_id'=>$scope,'update_id'=>$id,'received_at'=>now()])) return;
            } elseif (!DB::table('telegram_updates')->insertOrIgnore(['id'=>$id,'received_at'=>now()])) return;
            if (!RateLimiter::attempt('telegram-'.$scope.'-'.$sender,20,fn()=>true,60)) return;
            if ($expectedBinding===null && $cmd==='start' && preg_match('/^[a-f0-9]{32}$/D',$arg)) {
                $binding=DB::table('telegram_bindings')->where('bot_scope',$scope)->when($bot,fn($q)=>$q->where('user_id',$bot->user_id))->where('code_hash',hash('sha256',$arg))->where('expires_at','>',now())->whereNull('sender')->lockForUpdate()->first();
                if ($binding && !DB::table('telegram_bindings')->where(['bot_scope'=>$scope,'sender'=>$sender])->exists() && User::whereKey($binding->user_id)->where('suspended',false)->exists())
                    DB::table('telegram_bindings')->where('id',$binding->id)->update(['sender'=>$sender,'chat'=>$sender,'code_hash'=>null]);
                return;
            }
            $b=DB::table('telegram_bindings')->where(['bot_scope'=>$scope,'sender'=>$sender,'chat'=>$sender])->whereNotNull('confirmed_at')->lockForUpdate()->first();
            if (!$b || ($expectedBinding!==null && (int)$b->id!==$expectedBinding)) return;
            $u=User::whereKey($b->user_id)->where('suspended',false)->lockForUpdate()->first();
            if (!$u) return;
            if ($bot) {
                if ($bot->user_id !== $u->id) return;
                return $this->personal($current,$u,$b,$cmd,$arg,$id,$expectedBinding!==null);
            }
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
        if (isset($callback['id'])) Telegram::call('answerCallbackQuery',['callback_query_id'=>$callback['id']],
            $bot ? \Illuminate\Support\Facades\Crypt::decryptString($bot->token) : null);
        if ($replyKey && ($bot || DB::table('telegram_installation')->value('transport')==='webhook')) app(Outbox::class)->drain($replyKey);
    }
    private function personal(object $bot,User $u,object $binding,string $cmd,string $arg,int $id,bool $callback): ?string
    {
        $permissions = $bot->commands ? json_decode($bot->commands,true) : self::DEFAULTS;
        $owned = DB::table('accounts')->where('user_id',$u->id)->orderBy('id')->lockForUpdate()->get()
            ->filter(fn($a)=>Outbox::option($a,'commands'))->keyBy('id');
        $account = $owned->get($binding->selected_account) ?? ($owned->count()===1 ? $owned->first() : null);
        $button = fn($text,$action)=>['text'=>mb_substr($text,0,50),'callback_data'=>"d$binding->id:/$action"];
        $menu = [$button('Main menu','help')];
        $buttons = [];
        $digest = $subject = null;
        $category = 'commands';
        if ($cmd==='accounts' && $arg!=='' && ctype_digit($arg) && in_array('accounts',$permissions,true)) {
            $account = $owned->get((int)$arg);
            if (!$account) return null;
            DB::table('telegram_bindings')->where('id',$binding->id)->update(['selected_account'=>$account->id,'warm_digest'=>null,'warm_intent'=>null]);
            $cmd='help';
        }
        $controls = $account && Outbox::option($account,'controls');
        $allowed = array_filter(self::LABELS,fn($label,$name)=>in_array($name,$permissions,true)
            && ($controls || !in_array($name,['warmup','pause','resume'],true)),ARRAY_FILTER_USE_BOTH);
        if (in_array($cmd,['start','help'],true)) {
            $text = $account ? "DawnSync · $account->nickname" : 'DawnSync · Choose an account';
            $items = [];
            foreach ($allowed as $name=>$label) {
                if (!$account && !in_array($name,['accounts','health'])) continue;
                $items[] = $button($label,$name);
            }
            $buttons = array_chunk($items,2);
            if (!$items) $text = 'Enable commands for an account in DawnSync.';
        } elseif ($cmd==='accounts' && isset($allowed['accounts'])) {
            $text = $owned->isEmpty() ? 'Enable an account in Telegram settings.' : 'Choose an account';
            $page = ctype_digit($arg) ? 0 : (int)substr($arg,1);
            $page = max(0,min($page,(int)floor(max(0,$owned->count()-1)/10)));
            foreach ($owned->slice($page*10,10) as $a) $buttons[] = [$button("#$a->id · $a->nickname","accounts $a->id")];
            if ($page) $buttons[] = [$button('Previous','accounts p'.($page-1))];
            if ($owned->count()>($page+1)*10) $buttons[] = [$button('More','accounts p'.($page+1))];
        } elseif ($cmd==='health' && isset($allowed['health'])) {
            $text = $this->read($u,'health');
        } elseif (!$account) {
            $text = 'Select an account with /accounts first.';
        } elseif (in_array($cmd,['pause','resume','confirm','warmup'],true) && $controls) {
            $subject = $account->id;
            $category = 'controls';
            [$text,$buttons,$digest] = $this->action($u,$binding,$account,$cmd,$arg,$allowed,$callback,$button);
        } elseif (isset($allowed[$cmd])) {
            $subject = $account->id;
            $text = $account->nickname."\n".$this->read($u,$cmd,$subject);
        } else {
            $text = 'Command unavailable. Use /help.';
        }
        if (!in_array($cmd,['help','start'],true)) $buttons[] = $menu;
        $key = "personal-$bot->id-$id";
        Outbox::event($u,$category,$text,$key,null,$buttons,$digest,$subject);
        return $key;
    }

    private function action(User $u,object $b,object $account,string $cmd,string $arg,array $allowed,bool $callback,callable $button): array
    {
        $denied = ['Action unavailable. Open /help.',[],null];
        if ($cmd!=='confirm' && !isset($allowed[$cmd])) return $denied;
        if ($cmd==='warmup') {
            if (!$account->codex_profile || $account->paused) return ['Connect or resume this account first.',[],null];
            $code = bin2hex(random_bytes(12));
            $digest = hash('sha256',$code);
            DB::table('telegram_bindings')->where('id',$b->id)->update(['warm_digest'=>$digest,'warm_expires'=>null,
                'warm_intent'=>\App\Scheduling\WarmUps::intent($account)]);
            return ["Send one warm-up using {$account->nickname}’s subscription?",[[$button('Confirm warm-up',"confirm $code")]],$digest];
        }
        if ($cmd==='confirm') {
            $hash = hash('sha256',$arg);
            if ($b->warm_digest === $hash && $b->warm_expires>now()->toDateTimeString() && isset($allowed['warmup'])) {
                DB::table('telegram_bindings')->where('id',$b->id)->update(['warm_digest'=>null,'warm_intent'=>null,'warm_expires'=>null]);
                try {
                    $job = app(\App\Scheduling\WarmUps::class)->manual($u,$account->id,$b->warm_intent);
                    return ["$account->nickname · Warm-up #$job queued.",[],null];
                } catch (HttpExceptionInterface|\Illuminate\Validation\ValidationException) {
                    return ['Account changed or paused. Request a new warm-up.',[],null];
                }
            }
            $confirmation = DB::table('confirmations')->where(['digest'=>$hash,'binding_id'=>$b->id])->lockForUpdate()->first();
            if (!$confirmation || !isset($allowed[$confirmation->action])) return $denied;
            $schedule = $confirmation->schedule_id;
        } elseif ($arg==='') {
            $choices = DB::table('schedules')->where(['user_id'=>$u->id,'account_id'=>$account->id,
                'status'=>$cmd==='pause'?'active':'paused'])->limit(12)->get();
            $buttons = [];
            foreach ($choices as $s) $buttons[] = [$button("Schedule #$s->id","$cmd $s->id.$s->version")];
            return [$buttons ? "$account->nickname · Choose a schedule to $cmd." : 'No eligible schedules.',$buttons,null];
        } else {
            $schedule = explode('.',$arg)[0];
        }
        if (!ctype_digit((string)$schedule) || !DB::table('schedules')->where(['id'=>$schedule,'user_id'=>$u->id,
            'account_id'=>$account->id])->lockForUpdate()->first()) return $denied;
        $text = $this->control($u,$b,$cmd,$arg,$callback);
        if (preg_match('~/confirm ([a-f0-9]{24})$~',$text,$matches)) {
            return [$text,[[$button("Confirm $cmd","confirm ".$matches[1])]],hash('sha256',$matches[1])];
        }
        return [$text,[],null];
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
    public function read(User $u,string $cmd,?int $accountId=null): string
    {
        $s=DB::table('schedules')->where('user_id',$u->id);
        $jobs=DB::table('jobs as j')->join('accounts as a','a.id','=','j.account_id')->where('a.user_id',$u->id);
        if ($accountId) {
            $s->where('account_id',$accountId);
            $jobs->where('j.account_id',$accountId);
        }
        $local=fn($utc)=>Clock::telegram($utc, $u);
        if ($cmd==='usage' && $accountId) {
            $account = DB::table('accounts')->where(['id'=>$accountId,'user_id'=>$u->id])->first();
            if (!$account) return 'Account unavailable.';
            $usage = DB::table('usage_snapshots')->where('account_id',$accountId)->latest('observed_at')->latest('id')->first();
            if (!$usage) return 'Waiting for the first usage sync.';
            $lines = [($usage->source==='codex' ? 'Codex' : 'Manual').' · '.$local($usage->observed_at)];
            if ($account->sync_issue === 'sign-in required') $lines[] = 'Reconnect ChatGPT in Accounts.';
            elseif ($account->sync_issue) $lines[] = 'Usage is delayed. Showing the last reading.';
            elseif ($account->usage_status === 'retrying') $lines[] = 'Waiting for the next automatic usage check.';
            if ($usage->credits !== null) $lines[] = "Credits · $usage->credits";
            foreach (['short','weekly'] as $prefix) {
                $remaining = $usage->{$prefix.'_remaining'};
                $reset = $usage->{$prefix.'_reset'};
                $duration = $usage->{$prefix.'_minutes'};
                $label = $duration ? round($duration/60,1).' h' : ucfirst($prefix);
                if ($remaining!==null) $lines[] = "$label · $remaining% left".($reset ? ' · resets '.$local($reset) : '');
            }
            return implode("\n",$lines);
        }
        if ($cmd==='health') {
            $state=DB::table('service_state')->first();
            return 'Last start · '.($state->tick_started_at?$local($state->tick_started_at):'awaiting cron').
                '. Last completed · '.($state->heartbeat?$local($state->heartbeat):'awaiting completion').'.';
        }
        if ($cmd==='accounts') return DB::table('accounts')->where('user_id',$u->id)->orderBy('id')->limit(12)->get()->map(fn($a)=>$a->nickname.' · '.($a->paused?'paused':($a->codex_profile?'subscription connected':'manual record')))->implode("\n") ?: 'No accounts.';
        if (in_array($cmd,['next','status'])) {
            $next=$s->where('status','active')->orderBy('next_at')->first();
            $line=$next ? 'Next warm-up #'.$next->id.' · '.$local($next->next_at) : 'No active warm-up.';
            return $cmd==='status' ? $line."\n".$this->read($u,'last',$accountId) : $line;
        }
        if ($cmd==='errors') $jobs->whereIn('j.status',['failed','blocked','missed','uncertain','authorization required']);
        return $jobs->orderByDesc('j.id')->limit($cmd==='last'?1:10)->get(['j.*','a.nickname'])->map(fn($j)=>'#'.$j->id.' '.$j->nickname.' · '.$local($j->scheduled_at).' · '.$j->result)->implode("\n") ?: 'No matching jobs.';
    }
}
