<?php

declare(strict_types=1);

namespace App\Application\Costing\Command;

use App\Application\Command\CommandInterface;

/** Individual internal cost rates of a user (migration 203); empty input removes a rate. */
final class SaveUserCostRate implements CommandInterface
{
    public function __construct(
        public readonly string $userId,
        public readonly string $hourlyRate,
        public readonly string $dailyRate,
    ) {
    }
}
