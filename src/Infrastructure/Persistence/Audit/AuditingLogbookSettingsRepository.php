<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Logbook\LogbookSettings;
use App\Domain\Logbook\LogbookSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table logbook_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingLogbookSettingsRepository implements LogbookSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly LogbookSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'logbook_settings',
            singleton: 'logbook_settings',
        );
    }

    public function get(): LogbookSettings
    {
        return $this->inner->get();
    }

    public function save(LogbookSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
