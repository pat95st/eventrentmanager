<?php

declare(strict_types=1);

namespace App\Domain\RoutineMaintenance;

use DateTimeImmutable;

/**
 * Pure calculation of routine maintenance usage and status: operating hours
 * since the start of the cycle from the counter readings (counter resets are
 * respected), rentals and months against the thresholds.
 */
final class MaintenanceEvaluator
{
    /**
     * Operating hours used since $cycleStart. Without a baseline the reading
     * at or right before the cycle start is used, otherwise the first reading
     * after it ("counting starts when the rule is assigned"). A reading with
     * isReset starts a new segment: hours between the previous reading and
     * the reset are unknown and not counted.
     *
     * @param CounterReading[] $readings readings of one counter of one unit
     * @return float|null null = no reading recorded yet
     */
    public static function hoursUsed(array $readings, DateTimeImmutable $cycleStart, ?float $baseline): ?float
    {
        usort($readings, static fn (CounterReading $a, CounterReading $b) => $a->recordedAt <=> $b->recordedAt);
        $after = array_values(array_filter($readings, static fn (CounterReading $r) => $r->recordedAt > $cycleStart));

        if ($baseline === null) {
            $before = array_values(array_filter($readings, static fn (CounterReading $r) => $r->recordedAt <= $cycleStart));
            if ($before !== []) {
                $baseline = $before[count($before) - 1]->value;
            } elseif ($after !== []) {
                $baseline = array_shift($after)->value;
            } else {
                return null;
            }
        }

        $used = 0.0;
        $previous = $baseline;
        foreach ($after as $reading) {
            if (!$reading->isReset) {
                $used += max(0.0, $reading->value - $previous);
            }
            $previous = $reading->value;
        }

        return round($used, 1);
    }

    public static function evaluate(
        Thresholds $thresholds,
        ?float $hoursUsed,
        int $rentals,
        DateTimeImmutable $cycleStart,
        DateTimeImmutable $today,
        int $warnPercent,
    ): MaintenanceProgress {
        $dueDate = $thresholds->months !== null ? $cycleStart->setTime(0, 0)->modify('+' . $thresholds->months . ' months') : null;
        if ($thresholds->isEmpty()) {
            return new MaintenanceProgress(MaintenanceStatus::NotApplicable, $thresholds, $hoursUsed, $rentals, null, 0.0);
        }

        $ratios = [];
        if ($thresholds->hours !== null && $thresholds->hours > 0) {
            $ratios[] = ($hoursUsed ?? 0.0) / $thresholds->hours;
        }
        if ($thresholds->rentals !== null && $thresholds->rentals > 0) {
            $ratios[] = $rentals / $thresholds->rentals;
        }
        if ($dueDate !== null) {
            $start = $cycleStart->setTime(0, 0);
            $total = max(1, (int) $start->diff($dueDate)->days);
            $elapsed = $today->setTime(0, 0) < $start ? 0 : (int) $start->diff($today->setTime(0, 0))->days;
            $ratios[] = $elapsed / $total;
        }
        $ratio = $ratios === [] ? 0.0 : max($ratios);

        $status = match (true) {
            $ratio >= 1.0 => MaintenanceStatus::Due,
            $ratio >= max(1, min(100, $warnPercent)) / 100 && $warnPercent < 100 => MaintenanceStatus::DueSoon,
            default => MaintenanceStatus::Ok,
        };

        return new MaintenanceProgress($status, $thresholds, $hoursUsed, $rentals, $dueDate, $ratio);
    }
}
