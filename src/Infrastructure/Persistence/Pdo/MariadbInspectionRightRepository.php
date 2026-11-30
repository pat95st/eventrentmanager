<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Inspection\InspectionRight;
use App\Domain\Inspection\InspectionRightRepositoryInterface;
use DateTimeImmutable;
use PDO;

final class MariadbInspectionRightRepository implements InspectionRightRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(InspectionRight $right): void
    {
        $this->pdo->prepare(
            'INSERT INTO inspection_rights (id, name, description, is_active) VALUES (:id, :name, :description, :is_active)
             ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), is_active = VALUES(is_active)'
        )->execute([
            'id' => $right->id,
            'name' => $right->name,
            'description' => $right->description,
            'is_active' => (int) $right->isActive,
        ]);
    }

    public function findById(string $id): ?InspectionRight
    {
        $stmt = $this->pdo->prepare('SELECT * FROM inspection_rights WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? self::hydrate($row) : null;
    }

    public function findAll(bool $onlyActive = false): array
    {
        $rows = $this->pdo->query('SELECT * FROM inspection_rights' . ($onlyActive ? ' WHERE is_active = 1' : '') . ' ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);

        return array_map(self::hydrate(...), $rows);
    }

    public function isUsed(string $id): bool
    {
        foreach (['inspection_type_rights', 'user_inspection_rights'] as $table) {
            $stmt = $this->pdo->prepare("SELECT 1 FROM {$table} WHERE inspection_right_id = :id LIMIT 1");
            $stmt->execute(['id' => $id]);
            if ($stmt->fetchColumn() !== false) {
                return true;
            }
        }

        return false;
    }

    public function delete(string $id): void
    {
        $this->pdo->prepare('DELETE FROM inspection_rights WHERE id = :id')->execute(['id' => $id]);
    }

    public function forUser(string $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT inspection_right_id, valid_until FROM user_inspection_rights WHERE user_id = :id');
        $stmt->execute(['id' => $userId]);
        $result = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $result[$row['inspection_right_id']] = $row['valid_until'] !== null ? new DateTimeImmutable($row['valid_until']) : null;
        }

        return $result;
    }

    public function setForUser(string $userId, array $rights): void
    {
        $this->pdo->prepare('DELETE FROM user_inspection_rights WHERE user_id = :id')->execute(['id' => $userId]);
        $insert = $this->pdo->prepare('INSERT INTO user_inspection_rights (user_id, inspection_right_id, valid_until) VALUES (:user, :right, :valid_until)');
        foreach ($rights as $rightId => $validUntil) {
            $insert->execute(['user' => $userId, 'right' => $rightId, 'valid_until' => $validUntil?->format('Y-m-d')]);
        }
    }

    public function holdersOf(array $rightIds): array
    {
        if ($rightIds === []) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT user_id, inspection_right_id, valid_until FROM user_inspection_rights WHERE inspection_right_id IN (' . implode(',', array_fill(0, count($rightIds), '?')) . ')');
        $stmt->execute(array_values($rightIds));
        $result = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $result[$row['user_id']][$row['inspection_right_id']] = $row['valid_until'] !== null ? new DateTimeImmutable($row['valid_until']) : null;
        }

        return $result;
    }

    /** @param array<string, mixed> $row */
    private static function hydrate(array $row): InspectionRight
    {
        return new InspectionRight($row['id'], $row['name'], $row['description'], (bool) $row['is_active']);
    }
}
