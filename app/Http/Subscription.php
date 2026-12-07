<?php

namespace App\Http;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, DB};
use Illuminate\Support\Str;

final class Subscription
{
    public function change(Request $request, int $id, string $action)
    {
        DB::transaction(function () use ($request,$id,$action) {
            $user = User::whereKey($request->user()->id)->where('suspended',false)->lockForUpdate()->firstOrFail();
            $account = DB::table('accounts')->where(['id'=>$id,'user_id'=>$user->id])->lockForUpdate()->firstOrFail();
            $query = DB::table('codex_signins')->where(['account_id'=>$id,'user_id'=>$user->id]);
            if ($action === 'refresh') {
                abort_unless($account->codex_profile && !$account->paused,409);
                DB::table('accounts')->where('id',$id)->update(['usage_due'=>now(),'usage_status'=>'queued']);
                return;
            }
            abort_if($account->codex_profile,409);
            $query->delete();
            if ($action === 'connect') {
                DB::table('codex_signins')->insert(['profile'=>(string)Str::uuid(),'account_id'=>$id,
                    'user_id'=>$user->id,'state'=>'queued','expires_at'=>now()->addMinutes(12)]);
            }
        },3);
        return redirect('/accounts?account='.$id.'#subscription');
    }

    public static function status(object $account): array
    {
        if ($account->codex_profile) return ['state'=>'connected','usage'=>$account->usage_status];
        $row = DB::table('codex_signins')->where(['account_id'=>$account->id,'user_id'=>$account->user_id])
            ->where('expires_at','>',now())->first();
        if ($row?->state === 'queued' && $row->expires_at <= now()->addMinutes(10)->toDateTimeString()) {
            return ['state'=>'delayed','code'=>null];
        }
        return ['state'=>$row?->state ?? 'idle','code'=>$row?->code ? Crypt::decryptString($row->code) : null];
    }

    public function progress(Request $request, int $id)
    {
        $account = DB::table('accounts')->where(['id'=>$id,'user_id'=>$request->user()->id])->firstOrFail();
        return response()->json(self::status($account))->header('Cache-Control','private, no-store');
    }
}
