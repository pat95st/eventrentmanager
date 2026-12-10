<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\SecuritySettings;
use App\Domain\Settings\SecuritySettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table security_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingSecuritySettingsRepository implements SecuritySettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly SecuritySettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'security_settings',
            singleton: 'security_settings',
        );
    }

    public function get(): SecuritySettings
    {
        return $this->inner->get();
    }

    public function save(SecuritySettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
