<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\InvoiceSettings;
use App\Domain\Settings\InvoiceSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table invoice_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingInvoiceSettingsRepository implements InvoiceSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly InvoiceSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'invoice_settings',
            singleton: 'invoice_settings',
        );
    }

    public function get(): InvoiceSettings
    {
        return $this->inner->get();
    }

    public function save(InvoiceSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
