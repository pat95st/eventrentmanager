<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\OnlinePayment\OnlinePayment;
use App\Domain\OnlinePayment\OnlinePaymentProvider;
use App\Domain\OnlinePayment\OnlinePaymentRepositoryInterface;
use PDO;

/**
 * Audit log decorator for online payments, recorded on the invoice.
 * Reads are delegated unchanged.
 */
final class AuditingOnlinePaymentRepository implements OnlinePaymentRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly OnlinePaymentRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::INVOICE,
            'invoices',
            labelColumns: ['invoice_number'],
            children: [
                'online_payments' => ['table' => 'invoice_online_payments', 'fk' => 'invoice_id', 'order' => 'created_at, id', 'key' => 'id', 'ignore' => ['updated_at']],
            ],
        );
    }

    public function save(OnlinePayment $payment): void
    {
        $this->table->saveChildren('online_payments', $payment->invoiceId, fn () => $this->inner->save($payment));
    }

    public function findById(string $id): ?OnlinePayment
    {
        return $this->inner->findById($id);
    }

    public function findByProviderReference(OnlinePaymentProvider $provider, string $reference): ?OnlinePayment
    {
        return $this->inner->findByProviderReference($provider, $reference);
    }

    /**
     * @return OnlinePayment[] newest first
     */
    public function findByInvoice(string $invoiceId): array
    {
        return $this->inner->findByInvoice($invoiceId);
    }
}
