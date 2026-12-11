<?php

declare(strict_types=1);

namespace App\Application\Subrental;

/**
 * Calculation of an event: net revenue minus costs = contribution margin
 * (costs: subrentals, personnel, travel, wear, damages, goods and manual
 * extra costs, see GetRentalCalculationHandler).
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

    /**
     * Costs per column of the contribution margin (migration 203).
     *
     * @return array<string, float> CostCategory value => amount, every category present
     */
    public function totalsByCategory(): array
    {
        $totals = [];
        foreach (\App\Application\Costing\CostCategory::cases() as $category) {
            $totals[$category->value] = 0.0;
        }
        foreach ($this->costs as $line) {
            $totals[$line->category()->value] += $line->amount;
        }

        return array_map(static fn (float $amount) => round($amount, 2), $totals);
    }

    /** Whether the margin still contains planned values (or the revenue of an offer). */
    public function isPreliminary(): bool
    {
        return $this->hasPlannedCosts() || $this->revenue->source !== RentalRevenue::SOURCE_INVOICES;
    }

    public function isEmpty(): bool
    {
        return $this->revenue->source === RentalRevenue::SOURCE_NONE && $this->costs === [] && $this->directBilled === [];
    }
}
