<?php

declare(strict_types=1);

namespace App\Domain\Settings;

interface DocumentFooterSettingsRepositoryInterface
{
    public function get(): DocumentFooterSettings;

    public function save(DocumentFooterSettings $settings): void;
}
