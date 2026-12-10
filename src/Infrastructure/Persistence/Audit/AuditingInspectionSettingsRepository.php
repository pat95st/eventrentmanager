<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Inspection\InspectionSettings;
use App\Domain\Inspection\InspectionSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table inspection_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingInspectionSettingsRepository implements InspectionSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly InspectionSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'inspection_settings',
            singleton: 'inspection_settings',
        );
    }

    public function get(): InspectionSettings
    {
        return $this->inner->get();
    }

    public function save(InspectionSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
