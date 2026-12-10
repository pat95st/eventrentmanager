<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\VoucherSettings;
use App\Domain\Settings\VoucherSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table voucher_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingVoucherSettingsRepository implements VoucherSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly VoucherSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'voucher_settings',
            singleton: 'voucher_settings',
        );
    }

    public function get(): VoucherSettings
    {
        return $this->inner->get();
    }

    public function save(VoucherSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
