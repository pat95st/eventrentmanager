<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Customer\Customer;
use App\Domain\Customer\CustomerRepositoryInterface;
use PDO;

/**
 * Audit log decorator for customers.
 * Reads are delegated unchanged.
 */
final class AuditingCustomerRepository implements CustomerRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly CustomerRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::CUSTOMER,
            'customers',
            labelColumns: ['customer_number'],
            children: [
                'contacts' => ['table' => 'customer_contacts', 'fk' => 'customer_id', 'order' => 'sort_order, id', 'key' => 'id'],
            ],
        );
    }

    public function save(Customer $customer): void
    {
        $this->table->save($customer->id, fn () => $this->inner->save($customer));
    }

    public function findById(string $id): ?Customer
    {
        return $this->inner->findById($id);
    }

    /**
     * @param int|null $limit null = ohne LIMIT (z. B. für Dropdown-Auswahllisten, die alle Kunden benötigen).
     * @return Customer[] sortiert nach Nachname/Firmenname
     */
    public function findAll(?string $search = null, ?int $limit = null, ?int $offset = null): array
    {
        return $this->inner->findAll($search, $limit, $offset);
    }

    public function countAll(?string $search = null): int
    {
        return $this->inner->countAll($search);
    }

    public function delete(string $id): void
    {
        $this->table->delete($id, fn () => $this->inner->delete($id));
    }
}
