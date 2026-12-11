<?php

declare(strict_types=1);

namespace App\Domain\Costing;

/** Individual internal cost rates of a user (net, migration 203); null = not set. */
final class UserCostRate
{
    public function __construct(
        public readonly string $userId,
        public readonly ?string $hourlyRate = null,
        public readonly ?string $dailyRate = null,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->hourlyRate === null && $this->dailyRate === null;
    }
}
