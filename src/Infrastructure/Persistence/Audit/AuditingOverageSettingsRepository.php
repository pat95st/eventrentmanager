<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\OverageSettings;
use App\Domain\Settings\OverageSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table overage_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingOverageSettingsRepository implements OverageSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly OverageSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'overage_settings',
            singleton: 'overage_settings',
        );
    }

    public function get(): OverageSettings
    {
        return $this->inner->get();
    }

    public function save(OverageSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
