<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\InvoiceDueReminderSettings;
use App\Domain\Settings\InvoiceDueReminderSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table invoice_due_reminder_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingInvoiceDueReminderSettingsRepository implements InvoiceDueReminderSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly InvoiceDueReminderSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'invoice_due_reminder_settings',
            singleton: 'invoice_due_reminder_settings',
        );
    }

    public function get(): InvoiceDueReminderSettings
    {
        return $this->inner->get();
    }

    public function save(InvoiceDueReminderSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
