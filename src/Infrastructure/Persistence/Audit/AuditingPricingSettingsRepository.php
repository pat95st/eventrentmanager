<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\PricingSettings;
use App\Domain\Settings\PricingSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table pricing_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingPricingSettingsRepository implements PricingSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly PricingSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'pricing_settings',
            singleton: 'pricing_settings',
        );
    }

    public function get(): PricingSettings
    {
        return $this->inner->get();
    }

    public function save(PricingSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
