<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\SmtpSettings;
use App\Domain\Settings\SmtpSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table smtp_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingSmtpSettingsRepository implements SmtpSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly SmtpSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'smtp_settings',
            singleton: 'smtp_settings',
        );
    }

    public function get(): SmtpSettings
    {
        return $this->inner->get();
    }

    public function save(SmtpSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
