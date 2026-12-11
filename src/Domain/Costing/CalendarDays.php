<?php

declare(strict_types=1);

namespace App\Domain\Costing;

use DateTimeImmutable;

/** Counting calendar days for the cost calculation (migration 203). */
final class CalendarDays
{
    /** Number of calendar days from $from to $to, both included (at least 1). */
    public static function between(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        $start = $from->setTime(0, 0);
        $end = $to->setTime(0, 0);
        if ($end < $start) {
            return 1;
        }

        return (int) $start->diff($end)->days + 1;
    }

    /**
     * The single days from $from to $to (both included), as Y-m-d.
     *
     * @return list<string>
     */
    public static function list(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $days = [];
        $day = $from->setTime(0, 0);
        $end = $to->setTime(0, 0);
        for ($guard = 0; $day <= $end && $guard < 3660; $day = $day->modify('+1 day'), $guard++) {
            $days[] = $day->format('Y-m-d');
        }

        return $days === [] ? [$from->format('Y-m-d')] : $days;
    }
}
