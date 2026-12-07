<?php
namespace App\Http;
use App\Domains\Notifications\Telegram;
use App\Models\User;
use App\Scheduling\Planner;
use App\Scheduling\Tick;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class Workspace
{
    public function page(Request $r,string $page='dashboard')
    {
        $u=$r->user();
        $accounts=DB::table('accounts')->where('user_id',$u->id)->orderBy('id')->get();
        $account=$r->filled('account') ? $accounts->firstWhere('id',(int)$r->query('account')) : $accounts->first();
        if ($r->filled('account')) abort_unless($account,404);
        $query=DB::table('schedules as s')->join('accounts as a','a.id','=','s.account_id')->where('s.user_id',$u->id)
            ->select('s.*','a.nickname','a.paused as account_paused','a.codex_profile')->orderByDesc('s.id');
        $schedule=$page==='scheduler' && $r->filled('edit') ? (clone $query)->where('s.id',(int)$r->query('edit'))->firstOrFail() : null;
        $pageNumber=null;
        if ($page==='scheduler' && $r->filled('preview') && !$r->filled('page')) {
            $id=(int)$r->query('preview');
            abort_unless((clone $query)->where('s.id',$id)->exists(),404);
            $pageNumber=1+intdiv((clone $query)->where('s.id','>',$id)->count(),20);
        }
        $schedulePages=$page==='scheduler' ? (clone $query)->paginate(20,['*'],'page',$pageNumber)->withQueryString() : null;
        $schedules=$schedulePages?->getCollection() ?? (in_array($page,['dashboard','accounts'],true)
            ? $query->whereIn('s.status',['active','paused','pending approval'])->get() : collect());
        $focus=$schedules->where('account_id',$account?->id);
        $next=$focus->where('status','active')->sortBy('next_at')->first();
        $pending=$focus->firstWhere('status','pending approval');
        $usage=$account ? DB::table('usage_snapshots')->where('account_id',$account->id)
            ->when($account->codex_profile,fn($q)=>$q->where('source','codex'))->latest('observed_at')->latest('id')->first() : null;
        $binding=DB::table('telegram_bindings')->where('user_id',$u->id)->first();
        $state=DB::table('service_state')->first();
        $jobs=DB::table('jobs as j')->join('accounts as a','a.id','=','j.account_id')
            ->where('a.user_id',$u->id)->select('j.*','a.nickname')->orderByDesc('j.id');
        $latest=(clone $jobs)->where('j.account_id',$account?->id)->first();
        $receipt=$page==='activity' && $r->has('job');
        $filter=$page==='activity' && !$receipt ? ($r->validate(['status'=>'nullable|string|max:32'])['status']??'') : '';
        if ($receipt) {
            $jobs->where('j.id',$r->integer('job'));
        }
        if ($filter) $jobs->where('j.status',$filter);
        $history=$page==='activity' ? $jobs->paginate(15,['*'],'page',$receipt?1:null)->withQueryString() : null;
        abort_if($receipt && $history->isEmpty(),404);
        if ($history && $binding) {
            $key=fn($j)=>($j->operation==='codex'?'codex-':'job-').$j->id;
            $statuses=DB::table('outbox')->where('binding_id',$binding->id)
                ->whereIn('event_key',$history->getCollection()->map($key))->pluck('status','event_key');
            foreach ($history as $job) $job->telegram_status=$statuses->get($key($job));
        }
        $delivery=$binding && $latest ? DB::table('outbox')->where('binding_id',$binding->id)
            ->whereIn('event_key',['job-'.$latest->id,'codex-'.$latest->id])->first():null;
        $installation=in_array($page,['dashboard','settings'],true) && Telegram::webhookUrl()
            ? DB::table('telegram_installation')->firstOrFail(['manager_id','username','transport']) : null;
        $personal = DB::table('personal_bots')->where('user_id',$u->id)->first(['id','username','enabled']);
        $cards = $page === 'accounts' ? AccountCards::data($u,$accounts,$schedules) : [];
        return view($page,compact('cards','personal','u','accounts','account','schedules','schedule','schedulePages','next','pending','usage','binding','state','latest','history','receipt','filter','delivery','installation'));
    }
    public function account(Request $r)
    {
        $d=$r->validate(['nickname'=>'required|string|max:80','plan'=>'nullable|string|max:80']);
        $id=DB::transaction(function () use ($r,$d) {
            User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
            $this->uniqueNickname($r->user()->id,$d['nickname']);
            abort_if(DB::table('accounts')->where('user_id',$r->user()->id)->count()>=50,422,'Account limit reached.');
            return DB::table('accounts')->insertGetId($d+['user_id'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
        });
        return redirect('/accounts?account='.$id.'#account-'.$id)->with('status','Account added.');
    }
    private function uniqueNickname(int $owner, string $name, ?int $except = null): void
    {
        $names = DB::table('accounts')->where('user_id',$owner)
            ->when($except,fn($q)=>$q->where('id','<>',$except))->pluck('nickname');
        if ($names->contains(fn($existing)=>mb_strtolower($existing) === mb_strtolower($name))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['nickname'=>'Choose a different account nickname.']);
        }
    }

    public function warm(Request $r,int $id,\App\Scheduling\WarmUps $warmups)
    {
        $intent=$r->validate(['intent'=>'required|string|max:2000'])['intent'];
        try { $job=$warmups->manual($r->user(),$id,$intent); }
        catch (\Illuminate\Validation\ValidationException $e) {
            return redirect('/accounts?account='.$id)->withErrors($e->validator);
        }
        return redirect('/activity?job='.$job);
    }
    public function updateAccount(Request $r,int $id,string $action)
    {
        DB::transaction(function () use ($r,$id,$action) {
            User::whereKey($r->user()->id)->where('suspended',false)->lockForUpdate()->firstOrFail();
            $q=DB::table('accounts')->where(['id'=>$id,'user_id'=>$r->user()->id]);
            $a=(clone $q)->lockForUpdate()->firstOrFail();
            if ($action==='telegram') {
                $options = [];
                foreach (['started','reminder','attention','schedule','usage','commands','controls'] as $key) {
                    $options[$key] = $r->boolean($key);
                }
                $q->update(['telegram_options'=>json_encode($options)]);
                return;
            }
            if ($action==='usage') {
                abort_if($a->codex_profile,409,'This account now syncs usage automatically.');
                $d=$r->validate(['short_remaining'=>'nullable|required_without:weekly_remaining|integer|between:0,100','weekly_remaining'=>'nullable|required_without:short_remaining|integer|between:0,100','observed_at'=>'required|date_format:Y-m-d\TH:iP|before_or_equal:now']);
                $d['observed_at']=\Illuminate\Support\Carbon::parse($d['observed_at'])->utc();
                DB::table('usage_snapshots')->insert($d+['account_id'=>$id]); return;
            }
            if (in_array($action,['delete','disconnect','reconnect'],true)) {
                $r->validate(['current_password'=>'required|current_password']);
                if ($a->codex_profile) {
                    $dir=app(\App\Provider\CodexClient::class)->directory($a->codex_profile);
                    DB::afterCommit(fn()=>\Illuminate\Support\Facades\File::deleteDirectory($dir));
                }
                if ($action==='delete') { $q->delete(); return; }
                if ($action==='reconnect') {
                    abort_unless($a->codex_profile && hash_equals(hash('sha256',$a->codex_profile),$r->string('enrollment')->toString()),409);
                    Subscription::queue($id,$a->user_id);
                }
                $q->update(['subscription_key'=>null,'usage_failures'=>0,'auto_warmup'=>false,'sync_issue'=>null,'codex_profile'=>null,'codex_identity'=>null,'usage_due'=>null,'usage_status'=>null]);
                DB::table('usage_snapshots')->where(['account_id'=>$id,'source'=>'codex'])->delete();
                foreach (DB::table('schedules')->where(['user_id'=>$r->user()->id,'account_id'=>$id])->lockForUpdate()->get() as $plan) {
                    if ((json_decode($plan->rule,true)['operation']??'')==='codex' && !in_array($plan->status,['finished','cancelled'],true)) {
                        DB::table('schedules')->where('id',$plan->id)->update(['status'=>'pending approval','approved_version'=>null,'version'=>$plan->version+1]);
                    }
                }
                DB::table('jobs')->where(['account_id'=>$id,'operation'=>'codex','status'=>'queued'])->update(['status'=>'blocked','result'=>'Subscription disconnected.','finished_at'=>now()]);
                return;
            }
            if ($action==='rename') {
                $data=$r->validate(['nickname'=>'required|string|max:80','plan'=>'nullable|string|max:80']);
                $this->uniqueNickname($a->user_id,$data['nickname'],$id);
                $q->update($data);
                return;
            }
            abort_unless(in_array($action,['pause','resume']),404); $q->update(['paused'=>$action==='pause']);
            if ($action==='pause') DB::table('schedules')->where(['account_id'=>$id,'status'=>'active'])->update(['status'=>'paused','change_number'=>DB::raw('change_number + 1')]);
        },3);
        if ($action==='reconnect') return redirect('/accounts?account='.$id.'#account-'.$id);
        if ($action==='telegram') return back()->with('status','Account alerts and commands saved.');
        return redirect('/accounts?account='.($action==='delete'?'':$id))->with('status','Account updated.');
    }
    public function draft(Request $r)
    {
        $d=$r->validate(['account_id'=>'required|integer','schedule_id'=>'nullable|integer','version'=>'required|integer|min:0','timezone'=>'required|timezone:all',
            'recurrence'=>'required|in:once,daily,selected,split','date'=>'nullable|required_if:recurrence,once|date_format:Y-m-d',
            'days'=>'nullable|required_if:recurrence,selected,split|array|min:1|max:7','days.*'=>'integer|between:1,7|distinct',
            'operation'=>'sometimes|required|in:notification,codex','wake'=>'required|date_format:H:i','time'=>'required|date_format:H:i','weekend_time'=>'nullable|required_if:recurrence,split|date_format:H:i','weekend_wake'=>'nullable|required_if:recurrence,split|date_format:H:i']);
        $rule=array_diff_key($d,array_flip(['account_id','schedule_id','version']));
        $rule['days']=array_map('intval',$rule['days']??[]);
        $id=Planner::save($r->user(),$d['account_id'],$rule,$d['schedule_id']??null,(int)$d['version']);
        return redirect('/scheduler?preview='.$id.'#preview-'.$id)->with('status','Preview ready. Approval is required.');
    }
    public function schedule(Request $r,int $id,string $action,Tick $tick)
    {
        $d=$r->validate(['version'=>'required|integer','preview'=>'nullable|date_format:Y-m-d H:i:s','intent'=>'nullable|uuid']);
        $stale=DB::table('schedules')->where(['id'=>$id,'user_id'=>$r->user()->id])->first();
        if (in_array($action,['approve','resume','run'],true) && $stale && (Planner::summary($stale)['operation']??'')==='codex'
            && ($stale->version!==(int)$d['version'] || !$stale->enrollment)) {
            return redirect('/accounts?account='.$stale->account_id)->withErrors(['intent'=>'Schedule or enrollment changed. Review the account and preview again.']);
        }
        if ($action==='run') {
            $job=$tick->record($id,$r->user(),(int)$d['version'],$d['intent']??null);
            return redirect('/activity?job='.$job);
        }
        $notice=Planner::change($r->user(),$id,(int)$d['version'],$action,$d['preview']??null);
        return redirect('/scheduler')->with('status',$notice??'Schedule updated.');
    }
    public function link(Request $r,string $action)
    {
        $u=$r->user();
        $personal=DB::table('personal_bots')->where('user_id',$u->id)->first(['id','enabled']);
        if (!$personal && $u->admin) abort_unless($r->session()->get('mfa_until',0)>time(),403,'Verify operator access first.');
        $code=bin2hex(random_bytes(16));
        $menuKey=DB::transaction(function () use ($u,$action,$code,$personal) {
            User::whereKey($u->id)->where('suspended',false)->lockForUpdate()->firstOrFail();
            $q=DB::table('telegram_bindings')->where('user_id',$u->id);
            if ($action==='unlink') { $q->where('bot_scope',$personal?->id ?? 0)->delete(); return; }
            $scope = DB::table('personal_bots')->where('user_id',$u->id)->lockForUpdate()->first(['id','enabled']);
            abort_unless(Telegram::webhookUrl() && ($scope ? $scope->enabled : Telegram::ready()),409);
            abort_unless($scope?->id === $personal?->id,409);
            $q->where('bot_scope',$scope?->id ?? 0);
            if ($action==='confirm') {
                abort_unless($q->whereNull('confirmed_at')->whereNotNull('sender')->where('expires_at','>',now())->update(['confirmed_at'=>now(),'code_hash'=>null]),409,'Link request expired.');
                $binding=DB::table('telegram_bindings')->where('user_id',$u->id)->firstOrFail();
                \App\Domains\Notifications\Outbox::event($u,'commands','Your private chat is linked. Open the DawnSync menu.','linked-'.$binding->id,
                    null,[[['text'=>'Open menu','callback_data'=>'d'.$binding->id.':/help']]]);
                return 'linked-'.$binding->id;
            }
            abort_unless($action==='start',404);
            abort_if((clone $q)->whereNotNull('confirmed_at')->exists(),409,'Unlink your current chat first.');
            $q->delete(); DB::table('telegram_bindings')->insert(['user_id'=>$u->id,'bot_scope'=>$scope?->id ?? 0,'code_hash'=>hash('sha256',$code),'expires_at'=>now()->addMinutes(10)]);
        });
        if ($menuKey && ($personal || DB::table('telegram_installation')->value('bot_id'))) app(\App\Domains\Notifications\Outbox::class)->drain($menuKey);
        if ($action==='start') return redirect('/settings/telegram/link')->with('telegram_link_code',$code);
        return redirect($personal ? '/telegram?tab=accounts' : '/settings#telegram')->with('status','Telegram binding updated.');
    }
}
