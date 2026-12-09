<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Deposit\DepositOnlinePayment;
use App\Domain\Deposit\DepositOnlinePaymentRepositoryInterface;
use App\Domain\Deposit\DepositOnlinePaymentStatus;
use App\Domain\OnlinePayment\OnlinePaymentProvider;
use DateTimeImmutable;
use PDO;

final class MariadbDepositOnlinePaymentRepository implements DepositOnlinePaymentRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(DepositOnlinePayment $payment): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO deposit_online_payments (id, deposit_id, provider, provider_reference, transaction_id, amount, currency,
                status, failure_reason, expires_at, created_at, updated_at, completed_at)
             VALUES (:id, :deposit_id, :provider, :provider_reference, :transaction_id, :amount, :currency,
                :status, :failure_reason, :expires_at, :created_at, :updated_at, :completed_at)
             ON DUPLICATE KEY UPDATE provider_reference = VALUES(provider_reference), transaction_id = VALUES(transaction_id),
                status = VALUES(status), failure_reason = VALUES(failure_reason), expires_at = VALUES(expires_at),
                updated_at = VALUES(updated_at), completed_at = VALUES(completed_at)'
        );
        $stmt->execute([
            'id' => $payment->id,
            'deposit_id' => $payment->depositId,
            'provider' => $payment->provider->value,
            'provider_reference' => $payment->providerReference,
            'transaction_id' => $payment->transactionId,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'status' => $payment->status->value,
            'failure_reason' => $payment->failureReason !== null ? mb_substr($payment->failureReason, 0, 500) : null,
            'expires_at' => $payment->expiresAt?->format('Y-m-d H:i:s'),
            'created_at' => $payment->createdAt->format('Y-m-d H:i:s'),
            'updated_at' => $payment->updatedAt->format('Y-m-d H:i:s'),
            'completed_at' => $payment->completedAt?->format('Y-m-d H:i:s'),
        ]);
    }

    public function findById(string $id): ?DepositOnlinePayment
    {
        $stmt = $this->pdo->prepare('SELECT * FROM deposit_online_payments WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function findByProviderReference(OnlinePaymentProvider $provider, string $reference): ?DepositOnlinePayment
    {
        $stmt = $this->pdo->prepare('SELECT * FROM deposit_online_payments WHERE provider = :provider AND provider_reference = :reference ORDER BY created_at DESC LIMIT 1');
        $stmt->execute(['provider' => $provider->value, 'reference' => $reference]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function findByDeposit(string $depositId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM deposit_online_payments WHERE deposit_id = :deposit_id ORDER BY created_at');
        $stmt->execute(['deposit_id' => $depositId]);

        return array_map(fn (array $row) => $this->hydrate($row), $stmt->fetchAll());
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): DepositOnlinePayment
    {
        return new DepositOnlinePayment(
            id: (string) $row['id'],
            depositId: (string) $row['deposit_id'],
            provider: OnlinePaymentProvider::from((string) $row['provider']),
            providerReference: $row['provider_reference'] !== null ? (string) $row['provider_reference'] : null,
            transactionId: $row['transaction_id'] !== null ? (string) $row['transaction_id'] : null,
            amount: (string) $row['amount'],
            currency: (string) $row['currency'],
            status: DepositOnlinePaymentStatus::tryFrom((string) $row['status']) ?? DepositOnlinePaymentStatus::Failed,
            failureReason: $row['failure_reason'] !== null ? (string) $row['failure_reason'] : null,
            expiresAt: $row['expires_at'] !== null ? new DateTimeImmutable((string) $row['expires_at']) : null,
            createdAt: new DateTimeImmutable((string) $row['created_at']),
            updatedAt: new DateTimeImmutable((string) $row['updated_at']),
            completedAt: $row['completed_at'] !== null ? new DateTimeImmutable((string) $row['completed_at']) : null,
        );
    }
}
