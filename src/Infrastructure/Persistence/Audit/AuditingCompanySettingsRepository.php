<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\CompanySettings;
use App\Domain\Settings\CompanySettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table company_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingCompanySettingsRepository implements CompanySettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly CompanySettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'company_settings',
            singleton: 'company_settings',
        );
    }

    public function get(): CompanySettings
    {
        return $this->inner->get();
    }

    public function save(CompanySettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
