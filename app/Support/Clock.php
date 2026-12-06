<?php
namespace App\Support;
use Illuminate\Support\Carbon;
final class Clock
{
    public static function show($instant,?string $zone=null): string
    {
        if (!$instant) return 'None';
        $user=auth()->user(); $zone??=$user?->timezone??'UTC';
        $pattern=($user?->preferences['clock']??'24')==='12'?'D, M j Y · g:i a T':'D, M j Y · H:i T';
        return Carbon::parse($instant,'UTC')->setTimezone($zone)->format($pattern);
    }
}
