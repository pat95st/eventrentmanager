<?php

declare(strict_types=1);

namespace App\Domain\Costing;

/**
 * Global settings of the internal cost calculation (migration 203): default
 * internal cost rates of the staff (net, per hour and/or per day; null = not
 * set) and the standard hours per day that turn an hourly rate into a day.
 * Since migration 204 also the thresholds of the article profitability
 * report: default period in months, utilisation below which an article is a
 * sell candidate and above which a buy candidate, and the payback period of
 * a purchase compared to the subrental costs.
 */
final class CostingSettings
{
    public const MAX_HOURS_PER_DAY = 24;

    public function __construct(
        public readonly ?string $defaultHourlyRate = null,
        public readonly ?string $defaultDailyRate = null,
        public readonly string $standardHoursPerDay = '10.00',
        public readonly int $profitabilityMonths = 12,
        public readonly string $sellThresholdPercent = '10.00',
        public readonly string $buyThresholdPercent = '70.00',
        public readonly int $buyPaybackMonths = 24,
    ) {
    }

    /** Internal cost of one working hour: default hourly rate, else daily rate / standard hours; null = none set. */
    public function hourlyRate(): ?float
    {
        if ($this->defaultHourlyRate !== null) {
            return (float) $this->defaultHourlyRate;
        }

        return $this->defaultDailyRate !== null ? round((float) $this->defaultDailyRate / $this->hoursPerDay(), 2) : null;
    }

    public function hoursPerDay(): float
    {
        $hours = (float) $this->standardHoursPerDay;

        return $hours > 0 ? $hours : 10.0;
    }
}
