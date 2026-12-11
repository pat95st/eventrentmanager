<?php

declare(strict_types=1);

namespace App\Application\InventoryCount;

use App\Domain\InventoryCount\InventoryCount;
use App\Domain\InventoryCount\InventoryCountItem;
use App\Domain\InventoryCount\InventoryCountReadModelInterface;
use App\Domain\InventoryCount\InventoryCountRepositoryInterface;
use App\Domain\InventoryCount\InventoryReconciliation;

/** Computes the live reconciliation of an open count from its scans and the current unit states. */
final class InventoryCountReconciler
{
    public function __construct(
        private readonly InventoryCountRepositoryInterface $counts,
        private readonly InventoryCountReadModelInterface $units,
    ) {
    }

    /** @return InventoryCountItem[] */
    public function reconcile(InventoryCount $count): array
    {
        $unitIds = [];
        $unknown = [];
        foreach ($this->counts->findScans($count->id) as $scan) {
            if ($scan->inventoryNumberId !== null) {
                $unitIds[$scan->inventoryNumberId] = true;
            } else {
                $unknown[] = $scan->code;
            }
        }
        $expected = $count->warehouseId !== null ? $this->units->expectedUnits($count->warehouseId) : [];

        return InventoryReconciliation::reconcile($count, $expected, $this->units->unitsByIds(array_keys($unitIds)), $unknown);
    }
}
