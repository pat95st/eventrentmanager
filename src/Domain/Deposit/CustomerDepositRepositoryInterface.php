<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

/** Deposit columns of customers (migration 193). */
interface CustomerDepositRepositoryInterface
{
    public function forCustomer(string $customerId): CustomerDepositSetting;

    public function save(string $customerId, CustomerDepositSetting $setting): void;
}
