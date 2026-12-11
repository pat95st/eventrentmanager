<?php

declare(strict_types=1);

namespace App\Application\Subrental;

/**
 * Calculation of an event: net revenue minus costs = contribution margin.
 * $directBilled lists subrentals the supplier invoices to the organizer
 * directly: shown for information only, not deducted.
 */
final class RentalCalculation
{
    /**
     * @param RentalCostLine[] $costs
     * @param RentalCostLine[] $directBilled
     */
    public function __construct(
        public readonly RentalRevenue $revenue,
        public readonly array $costs,
        public readonly array $directBilled,
    ) {
    }

    public function totalCosts(): float
    {
        return round(array_sum(array_map(static fn (RentalCostLine $line) => $line->amount, $this->costs)), 2);
    }

    public function margin(): float
    {
        return round($this->revenue->net - $this->totalCosts(), 2);
    }

    public function marginPercent(): ?float
    {
        return $this->revenue->net > 0 ? round($this->margin() / $this->revenue->net * 100, 1) : null;
    }

    public function hasPlannedCosts(): bool
    {
        foreach ($this->costs as $line) {
            if ($line->planned) {
                return true;
            }
        }

        return false;
    }

    public function isEmpty(): bool
    {
        return $this->revenue->source === RentalRevenue::SOURCE_NONE && $this->costs === [] && $this->directBilled === [];
    }
}
