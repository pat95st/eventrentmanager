<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\OfferPdfSettings;
use App\Domain\Settings\OfferPdfSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table offer_pdf_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingOfferPdfSettingsRepository implements OfferPdfSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly OfferPdfSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'offer_pdf_settings',
            singleton: 'offer_pdf_settings',
        );
    }

    public function get(): OfferPdfSettings
    {
        return $this->inner->get();
    }

    public function save(OfferPdfSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
