<?php
namespace App\Scheduling;
use DateTimeImmutable as Instant;
use DateTimeZone as Zone;

/** Calendar arithmetic operates on civil dates. Offset candidates resolve DST folds explicitly. */
final class Calendar
{
    public static function next(array $rule, Instant $after): ?array
    {
        $utc = new Zone('UTC');
        $zone = new Zone($rule['timezone']);
        $today = new Instant($after->setTimezone($zone)->format('Y-m-d'), $utc);
        $date = $rule['recurrence'] === 'once' ? new Instant($rule['date'], $utc) : $today;
        $best = null;
        for ($i = 0; $i < 16; $i++, $date = $date->modify('+1 day')) {
            if ($rule['recurrence'] === 'once' && $i > 0) break;
            $day = (int) $date->format('N');
            $selected = in_array($day, $rule['days'] ?? [], true);
            if ($rule['recurrence'] === 'selected' && !$selected) continue;
            $alternate = $rule['recurrence'] === 'split' && !$selected;
            $wake = $rule[$alternate ? 'weekend_wake' : 'wake'];
            $wakeAt = self::resolve($date, $wake, $zone);
            if (!$wakeAt) continue;
            if (isset($rule['window_minutes'])) {
                $lead = $rule['window_minutes'] - $rule['remaining_minutes'];
                $at = $wakeAt->modify("-$lead minutes");
            } else {
                $operation = $rule[$alternate ? 'weekend_time' : 'time'];
                $opDate = $operation > $wake ? $date->modify('-1 day') : $date;
                $at = self::resolve($opDate, $operation, $zone);
            }
            if ($at && $at > $after && $at <= $wakeAt && (!$best || $at < $best['at'])) {
                $best = ['at'=>$at,'wake'=>$wakeAt];
                if ($rule['recurrence'] !== 'split') return $best;
            }
        }
        return $best;
    }

    private static function resolve(Instant $date, string $clock, Zone $zone): ?Instant
    {
        $wall = $date->format('Y-m-d').' '.$clock;
        $naive = (new Instant($wall, new Zone('UTC')))->getTimestamp();
        $offsets = array_column($zone->getTransitions($naive - 172800, $naive + 172800) ?: [], 'offset');
        rsort($offsets, SORT_NUMERIC);
        foreach (array_unique($offsets) as $offset) {
            $instant = new Instant('@'.($naive - $offset));
            if ($instant->setTimezone($zone)->format('Y-m-d H:i') === $wall) return $instant;
        }
        return null;
    }
}
