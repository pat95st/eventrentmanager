<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\IntegrationBaseSettings;
use App\Domain\Settings\IntegrationBaseSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table integration_base_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingIntegrationBaseSettingsRepository implements IntegrationBaseSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly IntegrationBaseSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'integration_base_settings',
            singleton: 'integration_base_settings',
        );
    }

    public function get(): IntegrationBaseSettings
    {
        return $this->inner->get();
    }

    public function save(IntegrationBaseSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
