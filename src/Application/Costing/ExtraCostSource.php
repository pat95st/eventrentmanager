<?php

declare(strict_types=1);

namespace App\Application\Costing;

use App\Application\Subrental\RentalCostLine;
use App\Domain\Costing\RentalExtraCostRepositoryInterface;
use App\Domain\Rental\Rental;

/** Additional costs of an event entered by hand (migration 203). */
final class ExtraCostSource implements RentalCostSourceInterface
{
    public function __construct(private readonly RentalExtraCostRepositoryInterface $extraCosts)
    {
    }

    public function costsFor(Rental $rental): array
    {
        $lines = [];
        foreach ($this->extraCosts->findByRental($rental->id) as $cost) {
            $lines[] = new RentalCostLine(
                kind: RentalCostLine::KIND_EXTRA,
                label: $cost->label . ' (' . $cost->category->label() . ')',
                amount: round((float) $cost->amount, 2),
                planned: false,
                href: $cost->receiptId !== null ? '/belege/' . $cost->receiptId : null,
                category: CostCategory::forExtraCost($cost->category),
                hint: 'manuell erfasst',
            );
        }

        return $lines;
    }
}
