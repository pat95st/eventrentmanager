<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Application\Audit\AuditReferenceResolverInterface;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Voucher\VoucherRedemption;
use App\Domain\Voucher\VoucherRedemptionRepositoryInterface;
use PDO;

/**
 * Audit log decorator for voucher redemptions, recorded on the voucher.
 * Reads are delegated unchanged.
 */
final class AuditingVoucherRedemptionRepository implements VoucherRedemptionRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly VoucherRedemptionRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::VOUCHER,
            'vouchers',
            ['rental_id' => AuditReferenceResolverInterface::RENTAL],
            labelColumns: ['code'],
            children: [
                'redemptions' => ['table' => 'voucher_redemptions', 'fk' => 'voucher_id', 'order' => 'redeemed_at, id', 'key' => 'id'],
            ],
        );
    }

    public function save(VoucherRedemption $redemption): void
    {
        $this->table->saveChildren('redemptions', $redemption->voucherId, fn () => $this->inner->save($redemption));
    }

    public function findByVoucherId(string $voucherId): ?VoucherRedemption
    {
        return $this->inner->findByVoucherId($voucherId);
    }

    public function findByRentalId(string $rentalId): ?VoucherRedemption
    {
        return $this->inner->findByRentalId($rentalId);
    }

    /**
     * @param string[] $voucherIds
     * @return array<string, VoucherRedemption> indiziert nach voucherId (für die Listenansicht, siehe VoucherController::index())
     */
    public function findByVoucherIds(array $voucherIds): array
    {
        return $this->inner->findByVoucherIds($voucherIds);
    }

    public function deleteByVoucherId(string $voucherId): void
    {
        $this->table->saveChildren('redemptions', $voucherId, fn () => $this->inner->deleteByVoucherId($voucherId));
    }
}
