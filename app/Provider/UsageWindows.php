<?php

namespace App\Provider;

use Illuminate\Support\Carbon;

final class UsageWindows
{
    public static function snapshot(int $id, ?array $limits): ?array
    {
        $short = $limits['primary'] ?? null;
        $weekly = $limits['secondary'] ?? null;
        $first = $short['windowDurationMins'] ?? null;
        $second = $weekly['windowDurationMins'] ?? null;
        if (($first === 10080 && (!$weekly || $second === 300)) || (!$short && $second === 300)) {
            [$short, $weekly] = [$weekly, $short];
        }

        $credits = $limits['credits'] ?? [];
        $balance = $credits['balance'] ?? null;
        $snapshot = ['account_id'=>$id, 'source'=>'codex', 'observed_at'=>now(),
            'credits'=>($credits['unlimited'] ?? false) ? 'Unlimited'
                : (is_numeric($balance) ? substr((string)$balance,0,64) : null)];
        foreach (['short'=>$short, 'weekly'=>$weekly] as $key=>$window) {
            if (!$window) continue;
            $used = $window['usedPercent'] ?? null;
            if (!is_numeric($used) || $used < 0 || $used > 100) return null;
            $snapshot[$key.'_remaining'] = 100 - (int)round($used);
            $minutes = $window['windowDurationMins'] ?? null;
            $reset = $window['resetsAt'] ?? null;
            $snapshot[$key.'_minutes'] = is_int($minutes) && $minutes > 0 && $minutes <= 525600 ? $minutes : null;
            $snapshot[$key.'_reset'] = is_int($reset) && $reset > 0 && $reset < 253402300800
                ? Carbon::createFromTimestampUTC($reset) : null;
        }

        return isset($snapshot['short_remaining']) || isset($snapshot['weekly_remaining']) ? $snapshot : null;
    }

    /** Only a recently observed, newly opened window can authorize an automatic job. */
    public static function occurrence(object $account, ?object $usage): ?string
    {
        if (!$account->auto_warmup || !$account->codex_profile || $account->paused || !$usage
            || $usage->source !== 'codex' || $usage->account_id !== $account->id
            || $account->usage_status !== 'current' || ($usage->weekly_remaining ?? 1) <= 0
            || ($usage->short_remaining ?? 1) <= 0) return null;

        $now = now()->timestamp;
        $age = $now - Carbon::parse($usage->observed_at,'UTC')->timestamp;
        if ($age < 0 || $age > 90) return null;
        $kind = isset($usage->short_remaining) ? 'short' : 'weekly';
        $reset = $usage->{$kind.'_reset'} ?? null;
        if (!$reset) return null;
        $end = Carbon::parse($reset,'UTC')->timestamp;
        $minutes = $usage->{$kind.'_minutes'} ?? ($kind === 'short' ? 300 : 10080);
        $elapsed = $now - ($end - 60 * $minutes);
        if ($end <= $now || $elapsed < 0 || $elapsed > 300) return null;

        return "reset/{$account->codex_profile}/$kind/$minutes/$end";
    }
}
