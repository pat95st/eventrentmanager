<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Customer\CustomerContact;
use App\Domain\Customer\CustomerContactRepositoryInterface;
use PDO;

/**
 * Audit log decorator for customer contacts, recorded on the customer.
 * Reads are delegated unchanged.
 */
final class AuditingCustomerContactRepository implements CustomerContactRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly CustomerContactRepositoryInterface $inner,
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

    /**
     * @return CustomerContact[] sortiert nach sort_order
     */
    public function findByCustomerId(string $customerId): array
    {
        return $this->inner->findByCustomerId($customerId);
    }

    public function findById(string $id): ?CustomerContact
    {
        return $this->inner->findById($id);
    }

    /**
     * @param CustomerContact[] $contacts
     */
    public function replaceForCustomer(string $customerId, array $contacts): void
    {
        $this->table->saveChildren('contacts', $customerId, fn () => $this->inner->replaceForCustomer($customerId, $contacts));
    }
}
