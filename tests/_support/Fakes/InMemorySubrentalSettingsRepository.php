<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\Subrental\SubrentalSettings;
use App\Domain\Subrental\SubrentalSettingsRepositoryInterface;

final class InMemorySubrentalSettingsRepository implements SubrentalSettingsRepositoryInterface
{
    public SubrentalSettings $settings;

    public function __construct(?SubrentalSettings $settings = null)
    {
        $this->settings = $settings ?? new SubrentalSettings();
    }

    public function get(): SubrentalSettings
    {
        return $this->settings;
    }

    public function save(SubrentalSettings $settings): void
    {
        $this->settings = $settings;
    }
}
