<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Routing\RoutingSettings;
use App\Domain\Routing\RoutingSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table routing_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingRoutingSettingsRepository implements RoutingSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly RoutingSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'routing_settings',
            singleton: 'routing_settings',
        );
    }

    public function get(): RoutingSettings
    {
        return $this->inner->get();
    }

    public function save(RoutingSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
