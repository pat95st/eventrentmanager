<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\OnlinePayment\OnlinePaymentSettings;
use App\Domain\OnlinePayment\OnlinePaymentSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table online_payment_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingOnlinePaymentSettingsRepository implements OnlinePaymentSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly OnlinePaymentSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'online_payment_settings',
            singleton: 'online_payment_settings',
        );
    }

    public function get(): OnlinePaymentSettings
    {
        return $this->inner->get();
    }

    public function save(OnlinePaymentSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
