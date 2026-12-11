<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\RoutineMaintenance\RoutineMaintenanceSettings;
use App\Domain\RoutineMaintenance\RoutineMaintenanceSettingsRepositoryInterface;

final class InMemoryRoutineMaintenanceSettingsRepository implements RoutineMaintenanceSettingsRepositoryInterface
{
    private RoutineMaintenanceSettings $settings;

    public function __construct()
    {
        $this->settings = new RoutineMaintenanceSettings(false, [], [], null, null);
    }

    public function get(): RoutineMaintenanceSettings
    {
        return $this->settings;
    }

    public function save(RoutineMaintenanceSettings $settings): void
    {
        $this->settings = $settings;
    }
}
