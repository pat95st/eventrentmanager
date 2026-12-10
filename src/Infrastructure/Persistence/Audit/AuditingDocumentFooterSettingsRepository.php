<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\DocumentFooterSettings;
use App\Domain\Settings\DocumentFooterSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table document_footer_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingDocumentFooterSettingsRepository implements DocumentFooterSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly DocumentFooterSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'document_footer_settings',
            singleton: 'document_footer_settings',
        );
    }

    public function get(): DocumentFooterSettings
    {
        return $this->inner->get();
    }

    public function save(DocumentFooterSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
