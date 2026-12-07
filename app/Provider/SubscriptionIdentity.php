<?php

namespace App\Provider;

use Illuminate\Support\Facades\DB;

final class SubscriptionIdentity
{
    public static function key(array $identity): string
    {
        $id = $identity['providerUserId'] ?? null;
        $value = is_string($id) && $id !== '' ? 'id:'.$id : 'email:'.mb_strtolower(trim($identity['email']));
        return hash_hmac('sha256',$value,config('app.key'));
    }

    /** Call inside a transaction after locking the owner. Never look up another owner's profiles. */
    public static function duplicate(int $owner, int $except, array $identity): bool
    {
        return DB::table('accounts')->where('user_id',$owner)->where('id','<>',$except)
            ->whereNotNull('codex_profile')->where(fn($q)=>$q->where('subscription_key',self::key($identity))
                ->orWhereRaw('LOWER(codex_identity) = ?', [mb_strtolower(trim($identity['email']))]))
            ->lockForUpdate()->first(['id']) !== null;
    }
}
