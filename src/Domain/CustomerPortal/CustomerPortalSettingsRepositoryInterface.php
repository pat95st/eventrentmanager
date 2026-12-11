<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal;

interface CustomerPortalSettingsRepositoryInterface
{
    public function get(): CustomerPortalSettings;

    public function save(CustomerPortalSettings $settings): void;
}
