<?php

declare(strict_types=1);

namespace App\Domain\Costing;

/**
 * Global settings of the internal cost calculation (migration 203): default
 * internal cost rates of the staff (net, per hour and/or per day; null = not
 * set) and the standard hours per day that turn an hourly rate into a day.
 */
final class CostingSettings
{
    public const MAX_HOURS_PER_DAY = 24;

    public function __construct(
        public readonly ?string $defaultHourlyRate = null,
        public readonly ?string $defaultDailyRate = null,
        public readonly string $standardHoursPerDay = '10.00',
    ) {
    }

    public function hoursPerDay(): float
    {
        $hours = (float) $this->standardHoursPerDay;

        return $hours > 0 ? $hours : 10.0;
    }
}
