<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Dunning\DunningSettings;
use App\Domain\Dunning\DunningSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table dunning_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingDunningSettingsRepository implements DunningSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly DunningSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'dunning_settings',
            singleton: 'dunning_settings',
        );
    }

    public function get(): DunningSettings
    {
        return $this->inner->get();
    }

    public function save(DunningSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
