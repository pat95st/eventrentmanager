<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Deposit\Deposit;
use App\Domain\Deposit\DepositRepositoryInterface;
use DateTimeImmutable;
use PDO;

final class MariadbDepositRepository implements DepositRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(Deposit $deposit): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO deposits (id, rental_id, amount_override, override_reason, payment_token, note, created_at, updated_at)
             VALUES (:id, :rental_id, :amount_override, :override_reason, :payment_token, :note, :created_at, :updated_at)
             ON DUPLICATE KEY UPDATE amount_override = VALUES(amount_override), override_reason = VALUES(override_reason),
                payment_token = VALUES(payment_token), note = VALUES(note), updated_at = VALUES(updated_at)'
        );
        $stmt->execute([
            'id' => $deposit->id,
            'rental_id' => $deposit->rentalId,
            'amount_override' => $deposit->amountOverride,
            'override_reason' => $deposit->overrideReason,
            'payment_token' => $deposit->paymentToken,
            'note' => $deposit->note,
            'created_at' => $deposit->createdAt->format('Y-m-d H:i:s'),
            'updated_at' => $deposit->updatedAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function findById(string $id): ?Deposit
    {
        return $this->findOne('id', $id);
    }

    public function findByRental(string $rentalId): ?Deposit
    {
        return $this->findOne('rental_id', $rentalId);
    }

    public function findByPaymentToken(string $token): ?Deposit
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }

        return $this->findOne('payment_token', $token);
    }

    public function findAll(): array
    {
        return array_map(fn (array $row) => $this->hydrate($row), $this->pdo->query('SELECT * FROM deposits ORDER BY created_at')->fetchAll());
    }

    public function damageInvoiceIds(string $rentalId): array
    {
        $stmt = $this->pdo->prepare("SELECT id FROM invoices WHERE source_rental_id = :rental_id AND kind = 'damage' ORDER BY created_at");
        $stmt->execute(['rental_id' => $rentalId]);

        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    private function findOne(string $column, string $value): ?Deposit
    {
        $stmt = $this->pdo->prepare("SELECT * FROM deposits WHERE $column = :value");
        $stmt->execute(['value' => $value]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): Deposit
    {
        return new Deposit(
            id: (string) $row['id'],
            rentalId: (string) $row['rental_id'],
            amountOverride: $row['amount_override'] !== null ? (string) $row['amount_override'] : null,
            overrideReason: $row['override_reason'] !== null ? (string) $row['override_reason'] : null,
            paymentToken: $row['payment_token'] !== null ? (string) $row['payment_token'] : null,
            note: $row['note'] !== null ? (string) $row['note'] : null,
            createdAt: new DateTimeImmutable((string) $row['created_at']),
            updatedAt: new DateTimeImmutable((string) $row['updated_at']),
        );
    }
}
