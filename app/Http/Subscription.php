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
            if ($action === 'automatic') {
                abort_unless($account->codex_profile && hash_equals(hash('sha256',$account->codex_profile),
                    $request->string('enrollment')->toString()),409,'Review the current subscription.');
                $enabled = $request->boolean('enabled');
                DB::table('accounts')->where('id',$id)->update(['auto_warmup'=>$enabled,'usage_due'=>now()]);
                if (!$enabled) DB::table('jobs')->where(['account_id'=>$id,'status'=>'queued'])
                    ->where('occurrence','like','reset/%')->update(['status'=>'blocked','finished_at'=>now(),
                        'result'=>'Automatic warm-ups disabled.']);
                return;
            }
            if ($action === 'refresh') {
                abort_unless($account->codex_profile && !$account->paused,409);
                DB::table('accounts')->where('id',$id)->update(['usage_due'=>now(),'usage_status'=>'queued']);
                return;
            }
            abort_if($account->codex_profile,409);
            $query->delete();
            if ($action === 'connect') {
                self::queue($id,$user->id);
            }
        },3);
        return redirect('/accounts?account='.$id.'#account-'.$id);
    }

    public static function queue(int $id, int $owner): void
    {
        DB::table('codex_signins')->insert(['profile'=>(string)Str::uuid(),'account_id'=>$id,
            'user_id'=>$owner,'state'=>'queued','expires_at'=>now()->addMinutes(12)]);
    }

    public static function status(object $account, ?object $row = null, bool $loaded = false): array
    {
        if ($account->codex_profile) return ['state'=>'connected','usage'=>$account->usage_status];
        if (!$loaded) $row = DB::table('codex_signins')->where(['account_id'=>$account->id,'user_id'=>$account->user_id])
            ->where('expires_at','>',now())->first();
        if ($row?->state === 'queued' && $row->expires_at <= now()->addMinutes(10)->toDateTimeString()) {
            return ['state'=>'delayed','code'=>null];
        }
        return ['state'=>$row?->state ?? 'idle','code'=>$row?->code ? Crypt::decryptString($row->code) : null];
    }

    public function progress(Request $request, int $id)
    {
        $account = DB::table('accounts')->where(['id'=>$id,'user_id'=>$request->user()->id])->firstOrFail();
        if ($request->boolean('usage')) {
            $usage = DB::table('usage_snapshots')->where('account_id',$account->id)
                ->latest('observed_at')->latest('id')->first();
            return response()->view('usage',compact('account','usage'))->header('Cache-Control','private, no-store');
        }
        return response()->json(self::status($account))->header('Cache-Control','private, no-store');
    }
}
