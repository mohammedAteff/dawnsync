<?php
namespace App\Identity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
final class Codes
{
    public static function issue(User $u,string $purpose): array
    {
        return DB::transaction(function () use ($u,$purpose) {
            User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            DB::table('recovery_codes')->where(['user_id'=>$u->id,'purpose'=>$purpose])->delete();
            $codes=[];
            for ($i=0;$i<6;$i++) {
                $codes[]= $code=bin2hex(random_bytes(16));
                DB::table('recovery_codes')->insert(['user_id'=>$u->id,'purpose'=>$purpose,'digest'=>hash('sha256',$code)]);
            }
            return $codes;
        });
    }
    public static function consume(User $u,string $purpose,string $code): bool
    {
        return 1===DB::table('recovery_codes')->where(['user_id'=>$u->id,'purpose'=>$purpose,'digest'=>hash('sha256',$code)])->delete();
    }
}
