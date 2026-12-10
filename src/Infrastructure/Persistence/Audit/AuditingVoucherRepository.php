<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Application\Audit\AuditReferenceResolverInterface;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Voucher\Voucher;
use App\Domain\Voucher\VoucherRepositoryInterface;
use PDO;

/**
 * Audit log decorator for vouchers and their customer restriction.
 * Reads are delegated unchanged.
 */
final class AuditingVoucherRepository implements VoucherRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly VoucherRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::VOUCHER,
            'vouchers',
            ['customer_id' => AuditReferenceResolverInterface::CUSTOMER],
            labelColumns: ['code'],
            children: [
                'customers' => ['table' => 'voucher_customers', 'fk' => 'voucher_id', 'order' => 'customer_id', 'key' => 'customer_id'],
            ],
        );
    }

    public function save(Voucher $voucher): void
    {
        $this->table->save($voucher->id, fn () => $this->inner->save($voucher));
    }

    public function findById(string $id): ?Voucher
    {
        return $this->inner->findById($id);
    }

    public function findByCode(string $code): ?Voucher
    {
        return $this->inner->findByCode($code);
    }

    /**
     * @return Voucher[] sortiert nach created_at absteigend (neueste zuerst)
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

    /**
     * @param string[] $customerIds
     */
    public function replaceCustomerRestriction(string $voucherId, array $customerIds): void
    {
        $this->table->saveChildren('customers', $voucherId, fn () => $this->inner->replaceCustomerRestriction($voucherId, $customerIds));
    }

    /**
     * @return string[] Leeres Array = keine Einschränkung (für alle Kunden gültig).
     */
    public function findCustomerIds(string $voucherId): array
    {
        return $this->inner->findCustomerIds($voucherId);
    }

    /**
     * @param string[] $voucherIds
     * @return array<string, string[]> voucherId => customerIds, NUR für Gutscheine MIT Einschränkung (unbeschränkte tauchen hier nicht auf)
     */
    public function findCustomerIdsForVouchers(array $voucherIds): array
    {
        return $this->inner->findCustomerIdsForVouchers($voucherIds);
    }
}
