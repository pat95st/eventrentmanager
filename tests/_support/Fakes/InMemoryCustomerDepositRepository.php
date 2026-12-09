<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\Deposit\CustomerDepositRepositoryInterface;
use App\Domain\Deposit\CustomerDepositSetting;
use App\Domain\Deposit\Deposit;
use App\Domain\Deposit\DepositRepositoryInterface;

final class InMemoryCustomerDepositRepository implements CustomerDepositRepositoryInterface
{
    /** @var array<string, CustomerDepositSetting> */
    public array $settings = [];

    public function forCustomer(string $customerId): CustomerDepositSetting
    {
        return $this->settings[$customerId] ?? new CustomerDepositSetting();
    }

    public function save(string $customerId, CustomerDepositSetting $setting): void
    {
        $this->settings[$customerId] = $setting;
    }
}
