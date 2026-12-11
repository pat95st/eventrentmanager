<?php

declare(strict_types=1);

namespace App\Application\Costing\Command;

use App\Application\Command\CommandInterface;

/** Global internal cost rates and standard hours per day (migration 203). */
final class SaveCostingSettings implements CommandInterface
{
    public function __construct(
        public readonly string $defaultHourlyRate,
        public readonly string $defaultDailyRate,
        public readonly string $standardHoursPerDay,
    ) {
    }
}
