<?php

namespace App\Support;

use App\Models\User;
use DateTimeZone;
use Illuminate\Support\Carbon;

final class Clock
{
    public static function show($instant, ?string $zone = null): string
    {
        if (!$instant) return 'None';
        $user = auth()->user();

        return self::local($instant, $zone ?? $user?->timezone ?? 'UTC', $user, 'D, M j Y · ');
    }

    public static function telegram($instant, User $user): string
    {
        return self::local($instant, $user->timezone, $user, 'Y-m-d ');
    }

    private static function local($instant, string $zone, ?User $user, string $date): string
    {
        $local = Carbon::parse($instant, 'UTC')->setTimezone($zone);
        $time = ($user?->preferences['clock'] ?? '24') === '12' ? 'g:i a' : 'H:i';

        return $local->format($date.$time).' '.self::offset($local->getOffset());
    }

    private static function offset(int $seconds): string
    {
        $minutes = intdiv(abs($seconds), 60);
        return 'UTC '.($seconds < 0 ? '-' : '+').intdiv($minutes, 60)
            .($minutes % 60 ? sprintf(':%02d', $minutes % 60) : '');
    }

    public static function city(string $zone): string
    {
        $parts = explode('/', str_replace('_', ' ', $zone));
        $city = array_pop($parts);

        return count($parts) > 1 ? $city.', '.$parts[1] : $city;
    }

    /** Use the current offset for selection only. Saved rules keep their geographic timezone. */
    public static function zones(): array
    {
        return once(function () {
            $now = now('UTC');
            $options = [];
            foreach (DateTimeZone::listIdentifiers() as $zone) {
                $offset = self::offset((new DateTimeZone($zone))->getOffset($now));
                $options[$zone] = $zone === 'UTC' ? $offset : self::city($zone).' ('.$offset.')';
            }
            asort($options, SORT_NATURAL | SORT_FLAG_CASE);

            return $options;
        });
    }
}
