<?php

declare(strict_types=1);

namespace App\Domain\RoutineMaintenance;

interface RoutineMaintenanceSettingsRepositoryInterface
{
    public function get(): RoutineMaintenanceSettings;

    public function save(RoutineMaintenanceSettings $settings): void;
}
