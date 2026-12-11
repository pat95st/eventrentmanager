<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\Costing\UserCostRate;
use App\Domain\Costing\UserCostRateRepositoryInterface;

final class InMemoryUserCostRateRepository implements UserCostRateRepositoryInterface
{
    /** @var array<string, UserCostRate> */
    private array $rates = [];

    public function find(string $userId): ?UserCostRate
    {
        return $this->rates[$userId] ?? null;
    }

    public function save(UserCostRate $rate): void
    {
        if ($rate->isEmpty()) {
            unset($this->rates[$rate->userId]);

            return;
        }
        $this->rates[$rate->userId] = $rate;
    }
}
