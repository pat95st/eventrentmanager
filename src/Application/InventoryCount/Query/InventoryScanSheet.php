<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Query;

use App\Domain\InventoryCount\InventoryCount;
use App\Domain\InventoryCount\InventoryUnitSnapshot;

final class InventoryScanSheet
{
    /**
     * @param InventoryUnitSnapshot[] $expected target list
     * @param array<string, string> $scanned unit id => category value of the units scanned so far
     */
    public function __construct(
        public readonly InventoryCount $count,
        public readonly array $expected,
        public readonly array $scanned,
        public readonly int $unknownCount,
    ) {
    }
}
