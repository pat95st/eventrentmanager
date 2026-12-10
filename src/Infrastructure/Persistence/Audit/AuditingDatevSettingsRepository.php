<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Datev\DatevSettings;
use App\Domain\Datev\DatevSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table datev_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingDatevSettingsRepository implements DatevSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly DatevSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'datev_settings',
            singleton: 'datev_settings',
        );
    }

    public function get(): DatevSettings
    {
        return $this->inner->get();
    }

    public function save(DatevSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
