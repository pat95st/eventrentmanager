<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Numbering\DocumentNumberingSettings;
use App\Domain\Numbering\DocumentNumberingSettingsRepositoryInterface;
use App\Domain\Numbering\NumberedDocumentType;
use PDO;

/**
 * Audit log decorator for document numbering (schemes and next numbers).
 * Reads are delegated unchanged.
 */
final class AuditingDocumentNumberingSettingsRepository implements DocumentNumberingSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly DocumentNumberingSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'document_numbering_settings',
            children: [
                'document_numbering_settings' => ['table' => 'document_numbering_settings', 'fk' => null, 'order' => 'document_type', 'key' => 'document_type'],
                'document_number_sequences' => ['table' => 'document_number_sequences', 'fk' => null, 'order' => 'document_type, sequence_year', 'key' => 'document_type,sequence_year'],
            ],
            singleton: 'document_numbering_settings',
        );
    }

    public function findByType(NumberedDocumentType $type): DocumentNumberingSettings
    {
        return $this->inner->findByType($type);
    }

    /**
     * @return DocumentNumberingSettings[] Alle vier Dokumenttypen, feste Reihenfolge siehe NumberedDocumentType::all().
     */
    public function findAll(): array
    {
        return $this->inner->findAll();
    }

    public function save(DocumentNumberingSettings $settings): void
    {
        $this->table->saveChildren('document_numbering_settings', 'document_numbering_settings', fn () => $this->inner->save($settings));
    }

    public function getNextNumber(NumberedDocumentType $type, int $year): int
    {
        return $this->inner->getNextNumber($type, $year);
    }

    public function setNextNumber(NumberedDocumentType $type, int $year, int $next): void
    {
        $this->table->saveChildren('document_number_sequences', 'document_numbering_settings', fn () => $this->inner->setNextNumber($type, $year, $next));
    }
}
