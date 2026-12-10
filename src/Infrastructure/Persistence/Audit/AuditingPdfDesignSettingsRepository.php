<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\PdfDesignSettings;
use App\Domain\Settings\PdfDesignSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table pdf_design_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingPdfDesignSettingsRepository implements PdfDesignSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly PdfDesignSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'pdf_design_settings',
            singleton: 'pdf_design_settings',
        );
    }

    public function get(): PdfDesignSettings
    {
        return $this->inner->get();
    }

    public function save(PdfDesignSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
