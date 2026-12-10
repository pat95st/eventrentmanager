<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Application\Audit\AuditReferenceResolverInterface;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Sale\Sale;
use App\Domain\Sale\SaleRepositoryInterface;
use PDO;

/**
 * Audit log decorator for sales.
 * Reads are delegated unchanged.
 */
final class AuditingSaleRepository implements SaleRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly SaleRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SALE,
            'sales',
            ['customer_id' => AuditReferenceResolverInterface::CUSTOMER, 'article_id' => AuditReferenceResolverInterface::ARTICLE, 'invoice_id' => AuditReferenceResolverInterface::INVOICE],
        );
    }

    public function save(Sale $sale): void
    {
        $this->table->save($sale->id, fn () => $this->inner->save($sale));
    }

    public function findById(string $id): ?Sale
    {
        return $this->inner->findById($id);
    }

    public function findByInventoryNumber(string $inventoryNumberId): ?Sale
    {
        return $this->inner->findByInventoryNumber($inventoryNumberId);
    }

    /**
     * @return Sale[]
     */
    public function findByArticle(string $articleId): array
    {
        return $this->inner->findByArticle($articleId);
    }

    /**
     * @return string[] IDs aller bereits verkauften Inventarnummern eines Artikels.
     */
    public function findSoldInventoryNumberIds(string $articleId): array
    {
        return $this->inner->findSoldInventoryNumberIds($articleId);
    }

    /**
     * @return Sale[]
     */
    public function search(?string $searchTerm, int $limit, int $offset): array
    {
        return $this->inner->search($searchTerm, $limit, $offset);
    }

    public function countSearch(?string $searchTerm): int
    {
        return $this->inner->countSearch($searchTerm);
    }
}
