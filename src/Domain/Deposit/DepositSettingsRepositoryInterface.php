<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

interface DepositSettingsRepositoryInterface
{
    public function get(): DepositSettings;

    public function save(DepositSettings $settings): void;
}
