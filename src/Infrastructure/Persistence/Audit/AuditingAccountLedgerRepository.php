<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Application\Audit\AuditReferenceResolverInterface;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Banking\AccountLedgerRepositoryInterface;
use App\Domain\Banking\AccountTransaction;
use DateTimeImmutable;
use PDO;

/**
 * Audit log decorator for the bank account ledger (transactions and opening balance).
 * Reads are delegated unchanged.
 */
final class AuditingAccountLedgerRepository implements AccountLedgerRepositoryInterface
{
    private readonly AuditTable $table;
    private readonly AuditTable $accounts;

    public function __construct(
        private readonly AccountLedgerRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::ACCOUNT_TRANSACTION,
            'account_transactions',
            ['bank_account_id' => AuditReferenceResolverInterface::BANK_ACCOUNT, 'invoice_id' => AuditReferenceResolverInterface::INVOICE],
            labelColumns: ['description', 'counterparty'],
        );
        $this->accounts = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::BANK_ACCOUNT,
            'bank_accounts',
            labelColumns: ['label'],
        );
    }

    /**
     * @return array{cents: int, date: ?DateTimeImmutable}
     */
    public function openingBalance(string $bankAccountId): array
    {
        return $this->inner->openingBalance($bankAccountId);
    }

    public function saveOpeningBalance(string $bankAccountId, int $cents, ?DateTimeImmutable $date): void
    {
        $this->accounts->save($bankAccountId, fn () => $this->inner->saveOpeningBalance($bankAccountId, $cents, $date));
    }

    /**
     * @return AccountTransaction[]
     */
    public function findBetween(string $bankAccountId, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return $this->inner->findBetween($bankAccountId, $from, $to);
    }

    public function sumBetween(string $bankAccountId, ?DateTimeImmutable $from, DateTimeImmutable $before): int
    {
        return $this->inner->sumBetween($bankAccountId, $from, $before);
    }

    public function findById(string $id): ?AccountTransaction
    {
        return $this->inner->findById($id);
    }

    /**
     * @return AccountTransaction[]
     */
    public function findByReceipt(string $receiptId): array
    {
        return $this->inner->findByReceipt($receiptId);
    }

    /**
     * @return AccountTransaction[]
     */
    public function findByInvoice(string $invoiceId): array
    {
        return $this->inner->findByInvoice($invoiceId);
    }

    public function importHashExists(string $bankAccountId, string $importHash): bool
    {
        return $this->inner->importHashExists($bankAccountId, $importHash);
    }

    public function save(AccountTransaction $transaction): void
    {
        $this->table->save($transaction->id, fn () => $this->inner->save($transaction));
    }

    public function delete(string $id): void
    {
        $this->table->delete($id, fn () => $this->inner->delete($id));
    }
}
