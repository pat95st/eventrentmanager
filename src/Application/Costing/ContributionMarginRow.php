<?php

declare(strict_types=1);

namespace App\Application\Costing;

use App\Application\Subrental\RentalCalculation;
use App\Domain\Rental\Rental;

/** One event in the contribution margin overview (migration 203). */
final class ContributionMarginRow
{
    public function __construct(
        public readonly Rental $rental,
        public readonly ?string $customerName,
        public readonly RentalCalculation $calculation,
    ) {
    }

    /** @return array<string, float> CostCategory value => amount */
    public function costsByCategory(): array
    {
        return $this->calculation->totalsByCategory();
    }

    public function hasWarnings(): bool
    {
        foreach ($this->calculation->costs as $line) {
            if ($line->hint !== null && (str_contains($line->hint, 'fehlt') || str_contains($line->hint, 'kein Kostensatz'))) {
                return true;
            }
        }

        return false;
    }
}
