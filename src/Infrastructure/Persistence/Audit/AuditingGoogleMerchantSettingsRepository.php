<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\GoogleMerchantSettings;
use App\Domain\Settings\GoogleMerchantSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table google_merchant_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingGoogleMerchantSettingsRepository implements GoogleMerchantSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly GoogleMerchantSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'google_merchant_settings',
            singleton: 'google_merchant_settings',
        );
    }

    public function get(): GoogleMerchantSettings
    {
        return $this->inner->get();
    }

    public function save(GoogleMerchantSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
