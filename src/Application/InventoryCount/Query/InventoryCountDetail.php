<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Query;

use App\Domain\InventoryCount\InventoryCount;
use App\Domain\InventoryCount\InventoryCountItem;
use App\Domain\InventoryCount\InventoryCountItemCategory;
use DateTimeImmutable;

final class InventoryCountDetail
{
    /**
     * @param InventoryCountItem[] $items
     * @param string[] $scannerNames
     */
    public function __construct(
        public readonly InventoryCount $count,
        public readonly array $items,
        public readonly int $scanCount,
        public readonly array $scannerNames,
        public readonly bool $live,
    ) {
    }

    /** @return InventoryCountItem[] */
    public function itemsIn(InventoryCountItemCategory $category): array
    {
        return array_values(array_filter($this->items, static fn (InventoryCountItem $i) => $i->category === $category));
    }

    /** @return array<string, int> category value => count */
    public function counts(): array
    {
        $counts = [];
        foreach (InventoryCountItemCategory::cases() as $category) {
            $counts[$category->value] = 0;
        }
        foreach ($this->items as $item) {
            $counts[$item->category->value]++;
        }

        return $counts;
    }

    public function cutoff(): DateTimeImmutable
    {
        return $this->count->notSeenCutoff($this->count->closedAt ?? new DateTimeImmutable());
    }
}
