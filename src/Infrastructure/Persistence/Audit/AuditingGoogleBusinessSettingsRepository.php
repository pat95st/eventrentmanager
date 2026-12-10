<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\GoogleBusinessSettings;
use App\Domain\Settings\GoogleBusinessSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table google_business_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingGoogleBusinessSettingsRepository implements GoogleBusinessSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly GoogleBusinessSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'google_business_settings',
            singleton: 'google_business_settings',
        );
    }

    public function get(): GoogleBusinessSettings
    {
        return $this->inner->get();
    }

    public function save(GoogleBusinessSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
