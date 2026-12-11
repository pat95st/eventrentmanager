<?php

declare(strict_types=1);

namespace App\Domain\Costing;

interface CostingSettingsRepositoryInterface
{
    public function get(): CostingSettings;

    public function save(CostingSettings $settings): void;
}
