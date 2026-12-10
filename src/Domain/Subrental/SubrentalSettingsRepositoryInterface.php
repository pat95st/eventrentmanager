<?php

declare(strict_types=1);

namespace App\Domain\Subrental;

interface SubrentalSettingsRepositoryInterface
{
    public function get(): SubrentalSettings;

    public function save(SubrentalSettings $settings): void;
}
