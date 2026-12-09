<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Deposit\DepositMethod;
use App\Domain\Deposit\DepositTransaction;
use App\Domain\Deposit\DepositTransactionRepositoryInterface;
use App\Domain\Deposit\DepositTransactionType;
use DateTimeImmutable;
use PDO;

final class MariadbDepositTransactionRepository implements DepositTransactionRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function add(DepositTransaction $transaction): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO deposit_transactions (id, deposit_id, type, amount, method, invoice_id, online_payment_id, reverses_id,
                reference, note, booked_on, created_by_user_id, created_by_name, created_at)
             VALUES (:id, :deposit_id, :type, :amount, :method, :invoice_id, :online_payment_id, :reverses_id,
                :reference, :note, :booked_on, :created_by_user_id, :created_by_name, :created_at)'
        );
        $stmt->execute([
            'id' => $transaction->id,
            'deposit_id' => $transaction->depositId,
            'type' => $transaction->type->value,
            'amount' => $transaction->amount,
            'method' => $transaction->method?->value,
            'invoice_id' => $transaction->invoiceId,
            'online_payment_id' => $transaction->onlinePaymentId,
            'reverses_id' => $transaction->reversesId,
            'reference' => $transaction->reference,
            'note' => $transaction->note,
            'booked_on' => $transaction->bookedOn->format('Y-m-d'),
            'created_by_user_id' => $transaction->createdByUserId,
            'created_by_name' => $transaction->createdByName,
            'created_at' => $transaction->createdAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function findById(string $id): ?DepositTransaction
    {
        $stmt = $this->pdo->prepare('SELECT * FROM deposit_transactions WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function findByDeposit(string $depositId): array
    {
        return $this->findBy('deposit_id', $depositId);
    }

    public function findByInvoice(string $invoiceId): array
    {
        return $this->findBy('invoice_id', $invoiceId);
    }

    /** @return DepositTransaction[] */
    private function findBy(string $column, string $value): array
    {
        // Reversals sort after the entries of the same second they reverse.
        $stmt = $this->pdo->prepare("SELECT * FROM deposit_transactions WHERE $column = :value ORDER BY created_at, (type = 'reversal'), booked_on");
        $stmt->execute(['value' => $value]);

        return array_map(fn (array $row) => $this->hydrate($row), $stmt->fetchAll());
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): DepositTransaction
    {
        return new DepositTransaction(
            id: (string) $row['id'],
            depositId: (string) $row['deposit_id'],
            type: DepositTransactionType::from((string) $row['type']),
            amount: (string) $row['amount'],
            method: $row['method'] !== null ? DepositMethod::tryFrom((string) $row['method']) : null,
            invoiceId: $row['invoice_id'] !== null ? (string) $row['invoice_id'] : null,
            onlinePaymentId: $row['online_payment_id'] !== null ? (string) $row['online_payment_id'] : null,
            reversesId: $row['reverses_id'] !== null ? (string) $row['reverses_id'] : null,
            reference: $row['reference'] !== null ? (string) $row['reference'] : null,
            note: $row['note'] !== null ? (string) $row['note'] : null,
            bookedOn: new DateTimeImmutable((string) $row['booked_on']),
            createdByUserId: $row['created_by_user_id'] !== null ? (string) $row['created_by_user_id'] : null,
            createdByName: $row['created_by_name'] !== null ? (string) $row['created_by_name'] : null,
            createdAt: new DateTimeImmutable((string) $row['created_at']),
        );
    }
}
