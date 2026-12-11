<?php

declare(strict_types=1);

namespace App\Application\Costing\Command;

use App\Application\Command\CommandInterface;

/** Global internal cost rates, standard hours per day (migration 203) and the thresholds of the article profitability (migration 204). */
final class SaveCostingSettings implements CommandInterface
{
    public function __construct(
        public readonly string $defaultHourlyRate,
        public readonly string $defaultDailyRate,
        public readonly string $standardHoursPerDay,
        public readonly string $profitabilityMonths = '12',
        public readonly string $sellThresholdPercent = '10',
        public readonly string $buyThresholdPercent = '70',
        public readonly string $buyPaybackMonths = '24',
    ) {
    }
}
