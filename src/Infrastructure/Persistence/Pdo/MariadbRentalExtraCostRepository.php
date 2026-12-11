<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Costing\ExtraCostCategory;
use App\Domain\Costing\RentalExtraCost;
use App\Domain\Costing\RentalExtraCostRepositoryInterface;
use DateTimeImmutable;
use PDO;

/** Table rental_extra_costs (migration 203). */
final class MariadbRentalExtraCostRepository implements RentalExtraCostRepositoryInterface
{
    private const COLUMNS = 'id, rental_id, category, label, amount, receipt_id, created_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findById(string $id): ?RentalExtraCost
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM rental_extra_costs WHERE id = :id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->hydrate($row) : null;
    }

    public function findByRental(string $rentalId): array
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM rental_extra_costs WHERE rental_id = :rental_id ORDER BY created_at, id');
        $statement->execute(['rental_id' => $rentalId]);

        return array_map(fn (array $row) => $this->hydrate($row), $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    public function save(RentalExtraCost $cost): void
    {
        $this->pdo->prepare(
            'INSERT INTO rental_extra_costs (id, rental_id, category, label, amount, receipt_id, created_at)
             VALUES (:id, :rental_id, :category, :label, :amount, :receipt_id, :created_at)
             ON DUPLICATE KEY UPDATE category = VALUES(category), label = VALUES(label), amount = VALUES(amount), receipt_id = VALUES(receipt_id)'
        )->execute([
            'id' => $cost->id,
            'rental_id' => $cost->rentalId,
            'category' => $cost->category->value,
            'label' => $cost->label,
            'amount' => $cost->amount,
            'receipt_id' => $cost->receiptId,
            'created_at' => $cost->createdAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function delete(string $id): void
    {
        $this->pdo->prepare('DELETE FROM rental_extra_costs WHERE id = :id')->execute(['id' => $id]);
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): RentalExtraCost
    {
        return new RentalExtraCost(
            (string) $row['id'],
            (string) $row['rental_id'],
            ExtraCostCategory::tryFrom((string) $row['category']) ?? ExtraCostCategory::Other,
            (string) $row['label'],
            (string) $row['amount'],
            $row['receipt_id'] !== null ? (string) $row['receipt_id'] : null,
            new DateTimeImmutable((string) $row['created_at']),
        );
    }
}
