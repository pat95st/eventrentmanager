<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\InvoicePdfSettings;
use App\Domain\Settings\InvoicePdfSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table invoice_pdf_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingInvoicePdfSettingsRepository implements InvoicePdfSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly InvoicePdfSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'invoice_pdf_settings',
            singleton: 'invoice_pdf_settings',
        );
    }

    public function get(): InvoicePdfSettings
    {
        return $this->inner->get();
    }

    public function save(InvoicePdfSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
