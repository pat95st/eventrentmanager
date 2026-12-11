<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Costing;

use App\Domain\Costing\CalendarDays;
use App\Domain\Costing\CostingSettings;
use App\Domain\Costing\CostRates;
use App\Domain\Costing\PersonnelCostCalculator;
use App\Domain\Costing\UserCostRate;
use App\Domain\Costing\WearCost;
use App\Domain\Costing\WorkTimeEntry;
use App\Domain\Costing\WorkTimeUnit;
use Codeception\Test\Unit;
use DateTimeImmutable;

/** Internal costs of the contribution margin per event (migration 203). */
final class CostingCalculationTest extends Unit
{
    public function testOwnRatesWinAndMissingRateIsDerivedFromTheOtherOne(): void
    {
        $settings = new CostingSettings('30.00', '280.00', '8.00');

        $own = CostRates::resolve(new UserCostRate('u1', '25.00', null), $settings);
        self::assertFalse($own->isDefault);
        self::assertSame(25.0, $own->perUnit(WorkTimeUnit::Hour));
        self::assertSame(200.0, $own->perUnit(WorkTimeUnit::Day), 'Own hourly rate × 8 standard hours, not the global day rate.');

        $default = CostRates::resolve(null, $settings);
        self::assertTrue($default->isDefault);
        self::assertSame(280.0, $default->perUnit(WorkTimeUnit::Day));

        $onlyDaily = CostRates::resolve(new UserCostRate('u2', null, '250.00'), new CostingSettings(null, null, '10.00'));
        self::assertSame(25.0, $onlyDaily->perUnit(WorkTimeUnit::Hour));

        self::assertNull(CostRates::resolve(null, new CostingSettings())->perUnit(WorkTimeUnit::Day));
    }

    public function testPlannedValueWithoutEntriesAndActualValueWithSnapshotRate(): void
    {
        $settings = new CostingSettings('30.00', null, '10.00');
        $rates = [
            'anna' => CostRates::resolve(new UserCostRate('anna', null, '300.00'), $settings),
            'ben' => CostRates::resolve(null, $settings),
            'carl' => CostRates::resolve(null, new CostingSettings()),
        ];
        $now = new DateTimeImmutable();
        $entries = [
            // saved with 28.00 €/h – a later rate change must not alter it
            new WorkTimeEntry('e1', 'r1', 'ben', null, WorkTimeUnit::Hour, '7.50', '28.00', null, null, $now),
            new WorkTimeEntry('e2', 'r1', 'ben', null, WorkTimeUnit::Day, '1.00', null, null, null, $now),
        ];

        $costs = PersonnelCostCalculator::calculate(
            ['anna' => 'Anna', 'ben' => 'Ben', 'carl' => 'Carl'],
            ['anna' => 3, 'ben' => 3, 'carl' => 2],
            $entries,
            $rates,
        );
        $byUser = [];
        foreach ($costs as $cost) {
            $byUser[$cost->userId] = $cost;
        }

        self::assertTrue($byUser['anna']->planned);
        self::assertSame(900.0, $byUser['anna']->amount);
        self::assertSame('3 Tage', $byUser['anna']->quantityLabel);

        self::assertFalse($byUser['ben']->planned);
        // 7.5 h × 28.00 + 1 day × (30.00 × 10 h, current default rate)
        self::assertSame(510.0, $byUser['ben']->amount);
        self::assertSame('1 Tag + 7,5 Stunden', $byUser['ben']->quantityLabel);
        self::assertSame('Standardsatz', $byUser['ben']->hint);

        self::assertSame(0.0, $byUser['carl']->amount);
        self::assertSame('kein Kostensatz hinterlegt', $byUser['carl']->hint);
    }

    public function testEntriesOfFormerTechniciansStillCount(): void
    {
        $now = new DateTimeImmutable();
        $costs = PersonnelCostCalculator::calculate(
            [],
            [],
            [new WorkTimeEntry('e1', 'r1', 'old', null, WorkTimeUnit::Hour, '2.00', '20.00', null, null, $now)],
            [],
            ['old' => 'Ehemalig'],
        );

        self::assertCount(1, $costs);
        self::assertSame('Ehemalig', $costs[0]->name);
        self::assertSame(40.0, $costs[0]->amount);
    }

    public function testWearIsSpreadOverTheUsefulLifePerDay(): void
    {
        // 1,825.00 € over 5 years = 1.00 € per day
        self::assertEqualsWithDelta(3.0, WearCost::amount(1825.0, 5, 3), 0.0001);
        self::assertSame(0.0, WearCost::amount(0.0, 5, 3));
        self::assertSame(0.0, WearCost::amount(500.0, 5, 0));
    }

    public function testCalendarDaysIncludeBothEnds(): void
    {
        self::assertSame(3, CalendarDays::between(new DateTimeImmutable('2026-06-10 18:00'), new DateTimeImmutable('2026-06-12 08:00')));
        self::assertSame(1, CalendarDays::between(new DateTimeImmutable('2026-06-10'), new DateTimeImmutable('2026-06-09')));
        self::assertSame(['2026-12-31', '2027-01-01'], CalendarDays::list(new DateTimeImmutable('2026-12-31 20:00'), new DateTimeImmutable('2027-01-01 02:00')));
    }
}
