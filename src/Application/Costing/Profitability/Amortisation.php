<?php

declare(strict_types=1);

namespace App\Application\Costing\Profitability;

/**
 * Amortisation of a unit or an article: amortised once the attributed
 * rental revenue plus sale proceeds reach the purchase price plus repair
 * costs. The forecast assumes the revenue of the last 12 months continues.
 */
final class Amortisation
{
    public function __construct(
        public readonly float $earned,
        public readonly ?float $cost, // null = purchase price unknown
        public readonly float $revenueLast12Months,
        public readonly bool $canEarn = true, // false for sold/retired units: no forecast
    ) {
    }

    public function progress(): ?float
    {
        return $this->cost !== null && $this->cost > 0 ? $this->earned / $this->cost : null;
    }

    public function isAmortised(): bool
    {
        return $this->cost !== null && $this->cost > 0 && $this->earned >= $this->cost;
    }

    /** Months until amortised at the current pace; null = already amortised, unknown or no recent revenue. */
    public function forecastMonths(): ?int
    {
        if (!$this->canEarn || $this->cost === null || $this->cost <= 0 || $this->isAmortised() || $this->revenueLast12Months <= 0) {
            return null;
        }

        return (int) ceil(($this->cost - $this->earned) / ($this->revenueLast12Months / 12));
    }
}
