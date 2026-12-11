<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\RoutineMaintenance;

use App\Domain\RoutineMaintenance\CounterReading;
use App\Domain\RoutineMaintenance\MaintenanceEvaluator;
use App\Domain\RoutineMaintenance\MaintenanceStatus;
use App\Domain\RoutineMaintenance\ReadingSource;
use App\Domain\RoutineMaintenance\Thresholds;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class MaintenanceEvaluatorTest extends Unit
{
    public function testHoursUsedStartsFromLastReadingBeforeCycleStart(): void
    {
        $readings = [
            $this->reading(100, '2026-01-10'),
            $this->reading(150, '2026-02-01'),
            $this->reading(180, '2026-03-01'),
            $this->reading(230, '2026-04-01'),
        ];

        self::assertSame(80.0, MaintenanceEvaluator::hoursUsed($readings, new DateTimeImmutable('2026-02-15'), null));
    }

    public function testHoursUsedUsesFirstReadingAfterStartWhenNothingBefore(): void
    {
        $readings = [$this->reading(400, '2026-02-01'), $this->reading(420.5, '2026-03-01')];

        self::assertSame(20.5, MaintenanceEvaluator::hoursUsed($readings, new DateTimeImmutable('2026-01-01'), null));
        self::assertNull(MaintenanceEvaluator::hoursUsed([], new DateTimeImmutable('2026-01-01'), null));
    }

    public function testExplicitBaselineAndCounterResets(): void
    {
        $readings = [
            $this->reading(500, '2026-01-01'),
            $this->reading(530, '2026-02-01'),
            $this->reading(5, '2026-03-01', reset: true), // lamp swapped: new counter starts at 5
            $this->reading(25, '2026-04-01'),
        ];

        // 500 -> 530 = 30, reset ignored, 5 -> 25 = 20
        self::assertSame(50.0, MaintenanceEvaluator::hoursUsed($readings, new DateTimeImmutable('2026-01-15'), 500.0));
    }

    public function testFirstReachedThresholdTriggers(): void
    {
        $start = new DateTimeImmutable('2026-01-01');
        $thresholds = new Thresholds(500.0, 50, 12);

        $ok = MaintenanceEvaluator::evaluate($thresholds, 100.0, 10, $start, new DateTimeImmutable('2026-03-01'), 90);
        self::assertSame(MaintenanceStatus::Ok, $ok->status);

        $byRentals = MaintenanceEvaluator::evaluate($thresholds, 100.0, 50, $start, new DateTimeImmutable('2026-03-01'), 90);
        self::assertSame(MaintenanceStatus::Due, $byRentals->status);
        self::assertStringContainsString('50 Vermietungen', $byRentals->reachedSummary(new DateTimeImmutable('2026-03-01')));

        $byTime = MaintenanceEvaluator::evaluate($thresholds, 0.0, 0, $start, new DateTimeImmutable('2027-01-01'), 90);
        self::assertSame(MaintenanceStatus::Due, $byTime->status);
        self::assertSame('2027-01-01', $byTime->dueDate?->format('Y-m-d'));
    }

    public function testWarnPercentGivesDueSoon(): void
    {
        $start = new DateTimeImmutable('2026-01-01');
        $today = new DateTimeImmutable('2026-02-01');

        self::assertSame(MaintenanceStatus::DueSoon, MaintenanceEvaluator::evaluate(new Thresholds(500.0, null, null), 455.0, 0, $start, $today, 90)->status);
        self::assertSame(MaintenanceStatus::Ok, MaintenanceEvaluator::evaluate(new Thresholds(500.0, null, null), 440.0, 0, $start, $today, 90)->status);
        self::assertSame(MaintenanceStatus::Ok, MaintenanceEvaluator::evaluate(new Thresholds(500.0, null, null), 499.0, 0, $start, $today, 100)->status, '100 % = no pre-warning');
        self::assertSame(MaintenanceStatus::NotApplicable, MaintenanceEvaluator::evaluate(new Thresholds(null, null, null), 0.0, 0, $start, $today, 90)->status);
    }

    public function testWithoutHoursKeepsStricterFallback(): void
    {
        $fallback = (new Thresholds(500.0, 60, 24))->withoutHours(40, null);

        self::assertNull($fallback->hours);
        self::assertSame(40, $fallback->rentals);
        self::assertSame(24, $fallback->months);
    }

    private function reading(float $value, string $at, bool $reset = false): CounterReading
    {
        static $n = 0;
        $n++;

        return new CounterReading('r' . $n, 'u1', 'c1', $value, $reset, ReadingSource::Manual, null, null, null, null, null, null, new DateTimeImmutable($at));
    }
}
