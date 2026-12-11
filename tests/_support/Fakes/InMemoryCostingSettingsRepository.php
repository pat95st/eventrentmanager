<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\Costing\CostingSettings;
use App\Domain\Costing\CostingSettingsRepositoryInterface;

final class InMemoryCostingSettingsRepository implements CostingSettingsRepositoryInterface
{
    public function __construct(private CostingSettings $settings = new CostingSettings())
    {
    }

    public function get(): CostingSettings
    {
        return $this->settings;
    }

    public function save(CostingSettings $settings): void
    {
        $this->settings = $settings;
    }
}
