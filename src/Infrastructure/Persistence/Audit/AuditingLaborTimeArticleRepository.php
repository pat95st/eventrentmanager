<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\LaborTime\LaborTimeArticle;
use App\Domain\LaborTime\LaborTimeArticleRepositoryInterface;
use PDO;

/**
 * Audit log decorator for labor time articles (hourly and daily rates).
 * Reads are delegated unchanged.
 */
final class AuditingLaborTimeArticleRepository implements LaborTimeArticleRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly LaborTimeArticleRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::LABOR_TIME_ARTICLE,
            'labor_time_articles',
            labelColumns: ['name'],
        );
    }

    public function save(LaborTimeArticle $laborTimeArticle): void
    {
        $this->table->save($laborTimeArticle->id, fn () => $this->inner->save($laborTimeArticle));
    }

    public function findById(string $id): ?LaborTimeArticle
    {
        return $this->inner->findById($id);
    }

    /**
     * @return LaborTimeArticle[] alphabetisch sortiert nach name
     */
    public function findAll(): array
    {
        return $this->inner->findAll();
    }

    public function existsByName(string $name, ?string $excludeId = null): bool
    {
        return $this->inner->existsByName($name, $excludeId);
    }

    public function isUsedByOfferItems(string $id): bool
    {
        return $this->inner->isUsedByOfferItems($id);
    }

    public function isUsedByInvoiceItems(string $id): bool
    {
        return $this->inner->isUsedByInvoiceItems($id);
    }

    public function delete(string $id): void
    {
        $this->table->delete($id, fn () => $this->inner->delete($id));
    }
}
