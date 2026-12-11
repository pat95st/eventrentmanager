<?php

declare(strict_types=1);

namespace App\Domain\Costing;

/**
 * Effective internal cost rates of one person (migration 203): the user's own
 * rates if at least one is set, otherwise the global rates. A missing rate
 * is derived from the other one with the standard hours per day.
 */
final class CostRates
{
    public function __construct(
        public readonly ?float $hourly,
        public readonly ?float $daily,
        public readonly float $hoursPerDay,
        public readonly bool $isDefault,
    ) {
    }

    public static function resolve(?UserCostRate $own, CostingSettings $settings): self
    {
        if ($own !== null && !$own->isEmpty()) {
            return new self(self::toFloat($own->hourlyRate), self::toFloat($own->dailyRate), $settings->hoursPerDay(), false);
        }

        return new self(self::toFloat($settings->defaultHourlyRate), self::toFloat($settings->defaultDailyRate), $settings->hoursPerDay(), true);
    }

    /** Cost per unit; null if neither rate is known. */
    public function perUnit(WorkTimeUnit $unit): ?float
    {
        return match ($unit) {
            WorkTimeUnit::Day => $this->daily ?? ($this->hourly !== null ? round($this->hourly * $this->hoursPerDay, 2) : null),
            WorkTimeUnit::Hour => $this->hourly ?? ($this->daily !== null ? round($this->daily / $this->hoursPerDay, 2) : null),
        };
    }

    public function isKnown(): bool
    {
        return $this->hourly !== null || $this->daily !== null;
    }

    private static function toFloat(?string $value): ?float
    {
        return $value !== null && $value !== '' ? (float) $value : null;
    }
}
