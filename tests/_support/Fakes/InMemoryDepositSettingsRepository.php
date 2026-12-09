<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\Deposit\Deposit;
use App\Domain\Deposit\DepositSettings;
use App\Domain\Deposit\DepositSettingsRepositoryInterface;

final class InMemoryDepositSettingsRepository implements DepositSettingsRepositoryInterface
{
    public function __construct(public DepositSettings $settings = new DepositSettings())
    {
    }

    public function get(): DepositSettings
    {
        return $this->settings;
    }

    public function save(DepositSettings $settings): void
    {
        $this->settings = $settings;
    }
}
