<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\MailboxSettings;
use App\Domain\Settings\MailboxSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table mailbox_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingMailboxSettingsRepository implements MailboxSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly MailboxSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'mailbox_settings',
            singleton: 'mailbox_settings',
        );
    }

    public function get(): MailboxSettings
    {
        return $this->inner->get();
    }

    public function save(MailboxSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
