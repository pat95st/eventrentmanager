<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Costing\WorkTimeEntry;
use App\Domain\Costing\WorkTimeEntryRepositoryInterface;
use App\Domain\Costing\WorkTimeUnit;
use DateTimeImmutable;
use PDO;

/** Table rental_work_times (migration 203). */
final class MariadbWorkTimeEntryRepository implements WorkTimeEntryRepositoryInterface
{
    private const COLUMNS = 'id, rental_id, user_id, work_date, unit, quantity, rate, note, created_by_user_id, created_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findById(string $id): ?WorkTimeEntry
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM rental_work_times WHERE id = :id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->hydrate($row) : null;
    }

    public function findByRental(string $rentalId): array
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM rental_work_times WHERE rental_id = :rental_id ORDER BY work_date IS NULL, work_date, created_at');
        $statement->execute(['rental_id' => $rentalId]);

        return array_map(fn (array $row) => $this->hydrate($row), $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    public function save(WorkTimeEntry $entry): void
    {
        $this->pdo->prepare(
            'INSERT INTO rental_work_times (id, rental_id, user_id, work_date, unit, quantity, rate, note, created_by_user_id, created_at)
             VALUES (:id, :rental_id, :user_id, :work_date, :unit, :quantity, :rate, :note, :created_by, :created_at)
             ON DUPLICATE KEY UPDATE work_date = VALUES(work_date), unit = VALUES(unit), quantity = VALUES(quantity),
                                     rate = VALUES(rate), note = VALUES(note)'
        )->execute([
            'id' => $entry->id,
            'rental_id' => $entry->rentalId,
            'user_id' => $entry->userId,
            'work_date' => $entry->workDate?->format('Y-m-d'),
            'unit' => $entry->unit->value,
            'quantity' => $entry->quantity,
            'rate' => $entry->rate,
            'note' => $entry->note,
            'created_by' => $entry->createdByUserId,
            'created_at' => $entry->createdAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function delete(string $id): void
    {
        $this->pdo->prepare('DELETE FROM rental_work_times WHERE id = :id')->execute(['id' => $id]);
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): WorkTimeEntry
    {
        return new WorkTimeEntry(
            id: (string) $row['id'],
            rentalId: (string) $row['rental_id'],
            userId: (string) $row['user_id'],
            workDate: $row['work_date'] !== null ? new DateTimeImmutable((string) $row['work_date']) : null,
            unit: WorkTimeUnit::tryFrom((string) $row['unit']) ?? WorkTimeUnit::Hour,
            quantity: (string) $row['quantity'],
            rate: $row['rate'] !== null ? (string) $row['rate'] : null,
            note: $row['note'] !== null ? (string) $row['note'] : null,
            createdByUserId: $row['created_by_user_id'] !== null ? (string) $row['created_by_user_id'] : null,
            createdAt: new DateTimeImmutable((string) $row['created_at']),
        );
    }
}
