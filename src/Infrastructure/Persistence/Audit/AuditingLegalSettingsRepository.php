<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\LegalSettings;
use App\Domain\Settings\LegalSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table legal_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingLegalSettingsRepository implements LegalSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly LegalSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'legal_settings',
            singleton: 'legal_settings',
        );
    }

    public function get(): LegalSettings
    {
        return $this->inner->get();
    }

    public function save(LegalSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
