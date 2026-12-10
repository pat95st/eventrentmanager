<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Supplier\Supplier;
use App\Domain\Supplier\SupplierRepositoryInterface;
use PDO;

/**
 * Audit log decorator for suppliers.
 * Reads are delegated unchanged.
 */
final class AuditingSupplierRepository implements SupplierRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly SupplierRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SUPPLIER,
            'suppliers',
            labelColumns: ['name'],
        );
    }

    public function save(Supplier $supplier): void
    {
        $this->table->save($supplier->id, fn () => $this->inner->save($supplier));
    }

    public function findById(string $id): ?Supplier
    {
        return $this->inner->findById($id);
    }

    /**
     * @param int|null $limit null = ohne LIMIT (z. B. für die Lieferanten-Auswahl beim Anlegen einer Inventurnummer).
     * @return Supplier[] sortiert nach Name
     */
    public function findAll(?string $search = null, ?int $limit = null, ?int $offset = null): array
    {
        return $this->inner->findAll($search, $limit, $offset);
    }

    public function countAll(?string $search = null): int
    {
        return $this->inner->countAll($search);
    }

    public function isUsedByInventoryNumbers(string $id): bool
    {
        return $this->inner->isUsedByInventoryNumbers($id);
    }

    public function isUsedByReceipts(string $id): bool
    {
        return $this->inner->isUsedByReceipts($id);
    }

    public function delete(string $id): void
    {
        $this->table->delete($id, fn () => $this->inner->delete($id));
    }
}
