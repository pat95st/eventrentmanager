<?php

declare(strict_types=1);

namespace App\Domain\InventoryCount;

use App\Shared\Uuid;

/**
 * Target/actual reconciliation of an inventory count. Pure function over
 * the target list of the warehouse, the scanned units and the unknown codes:
 *
 *  - scanned + retired                -> Reappeared (suggest reinstating)
 *  - scanned + sold/issued/in repair  -> Inconsistent (booking missing?)
 *  - scanned + no home warehouse      -> NoWarehouse (assign on close)
 *  - scanned + other home warehouse   -> WrongLocation (relocate on close)
 *  - scanned + this warehouse         -> Found
 *  - expected, not scanned, absent    -> ExpectedAbsent (issued / in repair)
 *  - expected, not scanned            -> Missing (with last seen)
 *  - code without unit                -> Unknown
 */
final class InventoryReconciliation
{
    /**
     * @param InventoryUnitSnapshot[] $expected target list of the warehouse
     * @param array<string, InventoryUnitSnapshot> $scanned scanned units by id
     * @param string[] $unknownCodes scanned codes without unit
     * @return InventoryCountItem[]
     */
    public static function reconcile(InventoryCount $count, array $expected, array $scanned, array $unknownCodes): array
    {
        $items = [];
        foreach ($scanned as $unit) {
            $category = self::categorizeScanned($count, $unit);
            $items[] = self::item($count, $category, $unit, $category === InventoryCountItemCategory::Inconsistent ? $unit->absenceReason() : null);
        }

        foreach ($expected as $unit) {
            if (isset($scanned[$unit->id])) {
                continue;
            }
            $reason = $unit->absenceReason();
            $items[] = self::item($count, $reason !== null ? InventoryCountItemCategory::ExpectedAbsent : InventoryCountItemCategory::Missing, $unit, $reason);
        }

        foreach (array_values(array_unique($unknownCodes)) as $code) {
            $items[] = new InventoryCountItem(Uuid::v4(), $count->id, InventoryCountItemCategory::Unknown, null, $code, null, null, null, null, null);
        }

        usort($items, static function (InventoryCountItem $a, InventoryCountItem $b): int {
            $order = array_flip(array_map(static fn (InventoryCountItemCategory $c) => $c->value, InventoryCountItemCategory::ordered()));

            return [$order[$a->category->value], $a->code] <=> [$order[$b->category->value], $b->code];
        });

        return $items;
    }

    /** Category of a unit that was scanned in this count (also used for the immediate scan feedback). */
    public static function categorizeScanned(InventoryCount $count, InventoryUnitSnapshot $unit): InventoryCountItemCategory
    {
        return match (true) {
            $unit->retired => InventoryCountItemCategory::Reappeared,
            $unit->absenceReason() !== null => InventoryCountItemCategory::Inconsistent,
            $unit->warehouseId === null => InventoryCountItemCategory::NoWarehouse,
            $unit->warehouseId !== $count->warehouseId => InventoryCountItemCategory::WrongLocation,
            default => InventoryCountItemCategory::Found,
        };
    }

    private static function item(InventoryCount $count, InventoryCountItemCategory $category, InventoryUnitSnapshot $unit, ?string $absenceReason): InventoryCountItem
    {
        return new InventoryCountItem(
            Uuid::v4(),
            $count->id,
            $category,
            $unit->id,
            $unit->number,
            $unit->articleLabel,
            $unit->lastSeenAt,
            $absenceReason,
            $unit->warehouseId,
            $unit->warehouseName,
        );
    }
}
