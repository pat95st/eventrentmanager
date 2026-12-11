<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\InventoryCount;

use App\Domain\InventoryCount\InventoryCount;
use App\Domain\InventoryCount\InventoryCountItem;
use App\Domain\InventoryCount\InventoryCountItemCategory as Category;
use App\Domain\InventoryCount\InventoryCountStatus;
use App\Domain\InventoryCount\InventoryReconciliation;
use App\Domain\InventoryCount\InventoryUnitSnapshot;
use App\Domain\Exception\ValidationException;
use Codeception\Test\Unit;
use DateTimeImmutable;

/** Target/actual reconciliation of an inventory count (migration 201). */
final class InventoryReconciliationTest extends Unit
{
    public function testCategorizesScannedExpectedAndUnknown(): void
    {
        $count = $this->newCount();
        $units = [
            'found' => $this->unit('found', 'w1'),
            'missing' => $this->unit('missing', 'w1', lastSeen: '2026-11-01'),
            'issued' => $this->unit('issued', 'w1', issued: true),
            'repair' => $this->unit('repair', 'w1', inRepair: true),
            'other' => $this->unit('other', 'w2'),
            'nowh' => $this->unit('nowh', null),
            'retired' => $this->unit('retired', 'w1', retired: true),
            'sold' => $this->unit('sold', 'w1', sold: true),
            'issuedscanned' => $this->unit('issuedscanned', 'w1', issued: true),
        ];
        $expected = [$units['found'], $units['missing'], $units['issued'], $units['repair'], $units['issuedscanned']];
        $scanned = array_intersect_key($units, array_flip(['found', 'other', 'nowh', 'retired', 'sold', 'issuedscanned']));

        $items = InventoryReconciliation::reconcile($count, $expected, $scanned, ['XYZ-1', 'XYZ-1']);
        $byCode = [];
        foreach ($items as $item) {
            $byCode[$item->code] = $item;
        }

        self::assertSame(Category::Found, $byCode['FOUND']->category);
        self::assertSame(Category::Missing, $byCode['MISSING']->category);
        self::assertSame(Category::ExpectedAbsent, $byCode['ISSUED']->category);
        self::assertSame(InventoryUnitSnapshot::ABSENT_ISSUED, $byCode['ISSUED']->absenceReason);
        self::assertSame(InventoryUnitSnapshot::ABSENT_REPAIR, $byCode['REPAIR']->absenceReason);
        self::assertSame(Category::WrongLocation, $byCode['OTHER']->category);
        self::assertSame('Lager w2', $byCode['OTHER']->expectedWarehouseName);
        self::assertSame(Category::NoWarehouse, $byCode['NOWH']->category);
        self::assertSame(Category::Reappeared, $byCode['RETIRED']->category);
        self::assertSame(Category::Inconsistent, $byCode['SOLD']->category);
        self::assertSame(Category::Inconsistent, $byCode['ISSUEDSCANNED']->category);
        self::assertSame(Category::Unknown, $byCode['XYZ-1']->category);
        self::assertCount(10, $items, '6 scanned + 3 expected but not scanned + 1 unknown code (listed once)');
        self::assertSame(Category::Missing, $items[0]->category, 'missing units come first');
    }

    public function testStaleMissingUnitsAreFlaggedByLastSeen(): void
    {
        $count = $this->newCount(months: 6);
        $cutoff = $count->notSeenCutoff(new DateTimeImmutable('2026-12-11'));
        $recent = new InventoryCountItem('i1', 'c1', Category::Missing, 'u1', 'A', null, new DateTimeImmutable('2026-10-01'), null, 'w1', 'Lager');
        $old = new InventoryCountItem('i2', 'c1', Category::Missing, 'u2', 'B', null, new DateTimeImmutable('2026-05-01'), null, 'w1', 'Lager');
        $found = new InventoryCountItem('i3', 'c1', Category::Found, 'u3', 'C', null, new DateTimeImmutable('2020-01-01'), null, 'w1', 'Lager');

        self::assertFalse($recent->isStale($cutoff));
        self::assertTrue($old->isStale($cutoff));
        self::assertFalse($found->isStale($cutoff), 'only missing units are stale');
    }

    public function testClosedCountCannotBeClosedOrCancelledAgain(): void
    {
        $count = $this->newCount();
        $count->close(new DateTimeImmutable(), 'u', 'Erika');
        self::assertSame(InventoryCountStatus::Abgeschlossen, $count->status);

        $this->expectException(ValidationException::class);
        $count->cancel(new DateTimeImmutable(), 'u', 'Erika');
    }

    private function newCount(int $months = 12): InventoryCount
    {
        return new InventoryCount('c1', 'w1', 'Hauptlager', InventoryCountStatus::Offen, $months, null, new DateTimeImmutable('2026-12-10 08:00'), 'u', 'Erika');
    }

    private function unit(string $id, ?string $warehouse, bool $retired = false, bool $sold = false, bool $issued = false, bool $inRepair = false, string $lastSeen = '2026-12-01'): InventoryUnitSnapshot
    {
        return new InventoryUnitSnapshot($id, strtoupper($id), 'a1', 'Mikrofon', $warehouse, $warehouse !== null ? 'Lager ' . $warehouse : null, $retired, $sold, $issued, $inRepair, new DateTimeImmutable($lastSeen));
    }
}
