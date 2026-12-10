<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Vehicle\VehicleSettings;
use App\Domain\Vehicle\VehicleSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table vehicle_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingVehicleSettingsRepository implements VehicleSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly VehicleSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'vehicle_settings',
            singleton: 'vehicle_settings',
        );
    }

    public function get(): VehicleSettings
    {
        return $this->inner->get();
    }

    public function save(VehicleSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
