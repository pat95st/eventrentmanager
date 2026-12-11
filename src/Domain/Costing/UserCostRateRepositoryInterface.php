<?php

declare(strict_types=1);

namespace App\Domain\Costing;

interface UserCostRateRepositoryInterface
{
    public function find(string $userId): ?UserCostRate;

    /** Saves the rates; a rate without any value is removed. */
    public function save(UserCostRate $rate): void;
}
