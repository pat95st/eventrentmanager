<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\CalDavSigningSettings;
use App\Domain\Settings\CalDavSigningSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table caldav_signing_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingCalDavSigningSettingsRepository implements CalDavSigningSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly CalDavSigningSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'caldav_signing_settings',
            singleton: 'caldav_signing_settings',
        );
    }

    public function get(): CalDavSigningSettings
    {
        return $this->inner->get();
    }

    public function save(CalDavSigningSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
