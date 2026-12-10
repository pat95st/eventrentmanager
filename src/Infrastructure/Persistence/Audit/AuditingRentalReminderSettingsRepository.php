<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\RentalReminderSettings;
use App\Domain\Settings\RentalReminderSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table rental_reminder_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingRentalReminderSettingsRepository implements RentalReminderSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly RentalReminderSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'rental_reminder_settings',
            singleton: 'rental_reminder_settings',
        );
    }

    public function get(): RentalReminderSettings
    {
        return $this->inner->get();
    }

    public function save(RentalReminderSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
