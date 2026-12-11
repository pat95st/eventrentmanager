<?php

declare(strict_types=1);

namespace App\Application\Costing;

use DateTimeImmutable;

/** Contribution margin of the events starting in a period, with totals (migration 203). */
final class ContributionMarginOverview
{
    /** @param ContributionMarginRow[] $rows */
    public function __construct(
        public readonly DateTimeImmutable $from,
        public readonly DateTimeImmutable $to,
        public readonly array $rows,
    ) {
    }

    public function totalRevenue(): float
    {
        return round(array_sum(array_map(static fn (ContributionMarginRow $row) => $row->calculation->revenue->net, $this->rows)), 2);
    }

    /** @return array<string, float> CostCategory value => amount */
    public function totalCostsByCategory(): array
    {
        $totals = [];
        foreach (CostCategory::cases() as $category) {
            $totals[$category->value] = 0.0;
        }
        foreach ($this->rows as $row) {
            foreach ($row->costsByCategory() as $category => $amount) {
                $totals[$category] += $amount;
            }
        }

        return array_map(static fn (float $amount) => round($amount, 2), $totals);
    }

    public function totalMargin(): float
    {
        return round(array_sum(array_map(static fn (ContributionMarginRow $row) => $row->calculation->margin(), $this->rows)), 2);
    }

    public function totalMarginPercent(): ?float
    {
        $revenue = $this->totalRevenue();

        return $revenue > 0 ? round($this->totalMargin() / $revenue * 100, 1) : null;
    }
}
