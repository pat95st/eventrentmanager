<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Technician\TechnicianSettings;
use App\Domain\Technician\TechnicianSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table technician_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingTechnicianSettingsRepository implements TechnicianSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly TechnicianSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'technician_settings',
            singleton: 'technician_settings',
        );
    }

    public function get(): TechnicianSettings
    {
        return $this->inner->get();
    }

    public function save(TechnicianSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
