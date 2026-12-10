<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use App\Domain\Rental\Rental;
use App\Domain\Subrental\Subrental;
use App\Domain\Supplier\Supplier;

/** A subrental with supplier, linked event, positions and costs. */
final class SubrentalListEntry
{
    /** @param SubrentalItemView[] $items */
    public function __construct(
        public readonly Subrental $subrental,
        public readonly ?Supplier $supplier,
        public readonly ?Rental $rental,
        public readonly array $items,
        public readonly float $plannedCost,
        public readonly float $effectiveCost,
    ) {
    }

    public function supplierName(): string
    {
        return $this->supplier?->name ?? '–';
    }

    public function hasActualCost(): bool
    {
        return $this->subrental->actualCost !== null;
    }

    public function articleQuantity(): int
    {
        $sum = 0;
        foreach ($this->items as $view) {
            if ($view->item->isArticle()) {
                $sum += $view->item->quantity;
            }
        }

        return $sum;
    }

    public function outstandingAtCustomers(): int
    {
        return array_sum(array_map(static fn (SubrentalItemView $view) => $view->outstandingAtCustomers, $this->items));
    }
}
