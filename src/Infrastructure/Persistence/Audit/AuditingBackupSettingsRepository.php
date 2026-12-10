<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Backup\BackupSettings;
use App\Domain\Backup\BackupSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table backup_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingBackupSettingsRepository implements BackupSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly BackupSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'backup_settings',
            singleton: 'backup_settings',
        );
    }

    public function get(): BackupSettings
    {
        return $this->inner->get();
    }

    public function save(BackupSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
