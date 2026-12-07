<?php

namespace App\Http;

use App\Models\User;
use App\Scheduling\WarmUps;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AccountCards
{
    public static function data(User $user, Collection $accounts, Collection $schedules): array
    {
        $ids = $accounts->pluck('id');
        $pending = DB::table('codex_signins')->where('user_id',$user->id)
            ->where('expires_at','>',now())->get()->keyBy('account_id');
        $jobs = DB::table('jobs')->whereIn('id',DB::table('jobs')->selectRaw('MAX(id)')
            ->whereIn('account_id',$ids)->groupBy('account_id'))->get()->keyBy('account_id');
        $busy = DB::table('jobs')->whereIn('account_id',$ids)->where('operation','codex')
            ->whereIn('status',['queued','running'])->pluck('account_id')->flip();
        // One query for the eight most recent measurements per owned account.
        $ranked = DB::table('usage_snapshots as us')->join('accounts as a','a.id','=','us.account_id')
            ->where('a.user_id',$user->id)->where(fn($q)=>$q->whereNull('a.codex_profile')->orWhere('us.source','codex'))
            ->selectRaw('us.*, ROW_NUMBER() OVER (PARTITION BY us.account_id ORDER BY us.observed_at DESC, us.id DESC) AS position_in_account');
        $readings = DB::query()->fromSub($ranked,'ranked')->where('position_in_account','<=',8)
            ->orderBy('position_in_account')->get()->groupBy('account_id');
        $next = $schedules->where('status','active')->sortBy('next_at')->groupBy('account_id');
        $cards = [];
        foreach ($accounts as $a) {
            $series = $readings->get($a->id,collect());
            $cards[$a->id] = [
                'usage'=>$series->first(), 'series'=>$series, 'latest'=>$jobs->get($a->id),
                'next'=>$next->get($a->id)?->first(), 'busy'=>$busy->has($a->id),
                'connection'=>Subscription::status($a,$pending->get($a->id),true),
                'eligible'=>$a->codex_profile && !$a->paused && !$busy->has($a->id) && $a->sync_issue !== 'sign-in required',
            ];
        }
        return $cards;
    }

    public function bulk(Request $request, string $action, WarmUps $warmups)
    {
        $owner = $request->user()->id;
        if ($action === 'refresh') {
            $count = DB::transaction(function () use ($owner) {
                User::whereKey($owner)->where('suspended',false)->lockForUpdate()->firstOrFail();
                return DB::table('accounts')->where('user_id',$owner)->whereNotNull('codex_profile')
                    ->where('paused',false)->update(['usage_due'=>now(),'usage_status'=>'queued']);
            },3);
            return redirect('/accounts')->with('status',"Usage refresh requested for $count accounts.");
        }

        $data = $request->validate(['confirm'=>'accepted','intents'=>'required|array|min:1|max:50',
            'intents.*'=>'required|string|max:2000|distinct']);
        $count = DB::transaction(function () use ($request,$owner,$data,$warmups) {
            $state = DB::table('service_state')->lockForUpdate()->first();
            abort_if($state->maintenance || $state->claims_paused,409);
            User::whereKey($owner)->where('suspended',false)->lockForUpdate()->firstOrFail();
            $queued = 0;
            foreach ($data['intents'] as $id=>$intent) {
                abort_unless(is_int($id),422);
                $a = DB::table('accounts')->where(['user_id'=>$owner,'id'=>$id])->lockForUpdate()->firstOrFail();
                if (!$a->codex_profile || $a->paused || $a->sync_issue === 'sign-in required') continue;
                if (DB::table('jobs')->where(['account_id'=>$id,'operation'=>'codex'])
                    ->whereIn('status',['queued','running'])->exists()) continue;
                $warmups->manual($request->user(),$id,$intent);
                $queued++;
            }
            return $queued;
        },3);
        return redirect('/activity')->with('status',"$count warm-up requests accepted. Paused or busy accounts were skipped.");
    }
}
