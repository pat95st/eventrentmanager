<?php

declare(strict_types=1);

namespace App\Application\Costing\Profitability;

/**
 * Profitability of one article: the sums over its units plus revenue that
 * could not be attributed to a unit (article without inventory numbers),
 * damages recorded without a unit and rental days of events whose units were
 * never issued (planned quantity only).
 */
final class ArticleProfitability
{
    /**
     * @param UnitProfitability[] $units
     */
    public function __construct(
        public readonly string $articleId,
        public readonly string $name,
        public readonly ?string $category,
        public readonly bool $active,
        public readonly array $units,
        public readonly float $unassignedRevenue,
        public readonly float $unassignedRevenueLast12Months,
        public readonly float $articleRepairCosts,
        public readonly int $plannedRentedDays,
        public readonly int $rentals,
        public readonly ?string $lastRentalOn,
        public readonly float $subrentalCost,
        public readonly ?float $subrentalPaybackMonths,
        public readonly bool $sellCandidate,
        public readonly bool $buyCandidate,
        public readonly ?string $buyReason,
    ) {
    }

    public function unitCount(): int
    {
        return count($this->units);
    }

    public function activeUnitCount(): int
    {
        return count(array_filter($this->units, static fn (UnitProfitability $u) => $u->isActive()));
    }

    public function purchaseTotal(): float
    {
        return array_sum(array_map(static fn (UnitProfitability $u) => $u->purchasePrice ?? 0.0, $this->units));
    }

    public function unitsWithoutPrice(): int
    {
        return count(array_filter($this->units, static fn (UnitProfitability $u) => $u->purchasePrice === null));
    }

    public function revenue(): float
    {
        return $this->unassignedRevenue + array_sum(array_map(static fn (UnitProfitability $u) => $u->revenue, $this->units));
    }

    public function saleProceeds(): float
    {
        return array_sum(array_map(static fn (UnitProfitability $u) => $u->saleProceeds, $this->units));
    }

    public function repairCosts(): float
    {
        return $this->articleRepairCosts + array_sum(array_map(static fn (UnitProfitability $u) => $u->repairCosts, $this->units));
    }

    public function availableDays(): int
    {
        return array_sum(array_map(static fn (UnitProfitability $u) => $u->availableDays, $this->units));
    }

    public function rentedDays(): int
    {
        return $this->plannedRentedDays + array_sum(array_map(static fn (UnitProfitability $u) => $u->rentedDays, $this->units));
    }

    public function rmaDays(): int
    {
        return array_sum(array_map(static fn (UnitProfitability $u) => $u->rmaDays, $this->units));
    }

    public function utilisation(): ?float
    {
        $available = $this->availableDays();

        return $available > 0 ? min(1.0, $this->rentedDays() / $available) : null;
    }

    public function daysSinceLastRental(\DateTimeImmutable $today): ?int
    {
        if ($this->lastRentalOn === null) {
            return null;
        }

        return max(0, (int) (new \DateTimeImmutable($this->lastRentalOn))->diff($today->setTime(0, 0))->days);
    }

    public function amortisedUnits(): int
    {
        return count(array_filter($this->units, static fn (UnitProfitability $u) => $u->amortisation()->isAmortised()));
    }

    public function amortisation(): Amortisation
    {
        $revenue12 = $this->unassignedRevenueLast12Months;
        foreach ($this->units as $unit) {
            $revenue12 += $unit->revenueLast12Months;
        }
        $hasPrice = $this->units !== [] && $this->unitsWithoutPrice() < $this->unitCount();

        return new Amortisation(
            $this->revenue() + $this->saleProceeds(),
            $hasPrice ? $this->purchaseTotal() + $this->repairCosts() : null,
            $revenue12,
            $this->activeUnitCount() > 0,
        );
    }
}
