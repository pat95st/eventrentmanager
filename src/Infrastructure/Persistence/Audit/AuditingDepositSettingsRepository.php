<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Deposit\DepositSettings;
use App\Domain\Deposit\DepositSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table deposit_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingDepositSettingsRepository implements DepositSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly DepositSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'deposit_settings',
            singleton: 'deposit_settings',
        );
    }

    public function get(): DepositSettings
    {
        return $this->inner->get();
    }

    public function save(DepositSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
