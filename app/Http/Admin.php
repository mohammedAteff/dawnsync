<?php
namespace App\Http;
use App\Models\User;
use App\Domains\Notifications\Outbox;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class Admin
{
    public function index(Request $r)
    {
        $state=DB::table('service_state')->first();
        $users=User::query()->when($r->filled('q'),fn($q)=>$q->where('username','like',mb_substr($r->query('q'),0,64).'%'))->orderBy('id')->paginate(20)->withQueryString();
        $counts=[]; foreach (['users','accounts','schedules','jobs'] as $t) $counts[$t]=DB::table($t)->count();
        $events=DB::table('audit')->latest('id')->limit(15)->get();
        $failures=DB::table('outbox')->whereIn('status',['failed','uncertain','sending'])->latest('id')->limit(15)->get(['id','status','available_at']);
        $missed=DB::table('jobs')->whereIn('status',['missed','failed','uncertain','blocked','authorization required'])->latest('id')->limit(15)->get(['id','status','scheduled_at']);
        return view('admin',compact('state','users','counts','events','failures','missed'));
    }
    public function update(Request $r)
    {
        $d=$r->validate(['action'=>'required|in:settings,suspend,reactivate,revoke,limit','target'=>'required_unless:action,settings|integer','schedule_limit'=>'required_if:action,settings,limit|integer|between:1,100','retention_days'=>'required_if:action,settings|integer|between:7,365']);
        DB::transaction(function () use ($r,$d) {
            if ($d['action']==='settings') {
                $v=array_intersect_key($d,array_flip(['schedule_limit','retention_days']));
                foreach (['registration','claims_paused','maintenance'] as $k) $v[$k]=$r->boolean($k);
                DB::table('service_state')->where('id',1)->update($v);
            } else {
                $u=User::whereKey($d['target'])->lockForUpdate()->firstOrFail(); abort_if($u->admin,403);
                if ($d['action']==='limit') $u->schedule_limit=$d['schedule_limit'];
                if ($d['action']==='suspend' || $d['action']==='reactivate') $u->suspended=$d['action']==='suspend';
                if ($d['action']!=='limit') $u->epoch++;
                $u->save();
                if ($u->suspended) {
                    DB::table('schedules')->where(['user_id'=>$u->id,'status'=>'active'])->update(['status'=>'paused']);
                    DB::table('telegram_bindings')->where('user_id',$u->id)->delete();
                }
            }
            DB::table('audit')->insert(['actor'=>$r->user()->id,'event'=>$d['action'],'subject'=>$d['target']??null,'at'=>now()]);
            Outbox::event($r->user(),'service','Operator change: '.$d['action'].'.','admin-'.\Illuminate\Support\Str::uuid());
        },3);
        return back()->with('status','Operator change recorded.');
    }
}
