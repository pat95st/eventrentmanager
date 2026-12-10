<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Push\PushSettings;
use App\Domain\Push\PushSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table push_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingPushSettingsRepository implements PushSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly PushSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'push_settings',
            singleton: 'push_settings',
        );
    }

    public function get(): PushSettings
    {
        return $this->inner->get();
    }

    public function save(PushSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
