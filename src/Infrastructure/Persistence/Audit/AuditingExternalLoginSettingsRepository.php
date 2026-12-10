<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\ExternalLoginSettings;
use App\Domain\Settings\ExternalLoginSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table external_login_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingExternalLoginSettingsRepository implements ExternalLoginSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly ExternalLoginSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'external_login_settings',
            singleton: 'external_login_settings',
        );
    }

    public function get(): ExternalLoginSettings
    {
        return $this->inner->get();
    }

    public function save(ExternalLoginSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
