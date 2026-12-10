<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Damage\DamageSettings;
use App\Domain\Damage\DamageSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table damage_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingDamageSettingsRepository implements DamageSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly DamageSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'damage_settings',
            singleton: 'damage_settings',
        );
    }

    public function get(): DamageSettings
    {
        return $this->inner->get();
    }

    public function save(DamageSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
