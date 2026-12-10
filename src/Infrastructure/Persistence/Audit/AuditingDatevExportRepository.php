<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Datev\DatevExport;
use App\Domain\Datev\DatevExportRepositoryInterface;
use DateTimeImmutable;
use PDO;

/**
 * Records every DATEV export as an "exported" event.
 * Reads are delegated unchanged.
 */
final class AuditingDatevExportRepository implements DatevExportRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly DatevExportRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::DATEV_EXPORT,
            'datev_exports',
            ignore: [],
            createdAction: AuditAction::EXPORTED,
        );
    }

    public function save(DatevExport $export): void
    {
        $this->table->save($export->id, fn () => $this->inner->save($export));
    }

    /**
     * @return DatevExport[] neueste zuerst
     */
    public function findRecent(int $limit): array
    {
        return $this->inner->findRecent($limit);
    }

    public function existsAutoSentForPeriod(DateTimeImmutable $from, DateTimeImmutable $to): bool
    {
        return $this->inner->existsAutoSentForPeriod($from, $to);
    }
}
