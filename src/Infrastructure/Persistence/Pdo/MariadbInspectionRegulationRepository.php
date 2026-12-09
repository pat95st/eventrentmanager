<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Inspection\InspectionRegulation;
use App\Domain\Inspection\InspectionRegulationRepositoryInterface;
use PDO;

final class MariadbInspectionRegulationRepository implements InspectionRegulationRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(InspectionRegulation $regulation): void
    {
        $this->pdo->prepare(
            'INSERT INTO inspection_regulations (id, code, title, url, is_active, sort_order)
             VALUES (:id, :code, :title, :url, :is_active, :sort_order)
             ON DUPLICATE KEY UPDATE code = VALUES(code), title = VALUES(title), url = VALUES(url),
                is_active = VALUES(is_active), sort_order = VALUES(sort_order)'
        )->execute([
            'id' => $regulation->id,
            'code' => $regulation->code,
            'title' => $regulation->title,
            'url' => $regulation->url,
            'is_active' => (int) $regulation->isActive,
            'sort_order' => $regulation->sortOrder,
        ]);
    }

    public function findById(string $id): ?InspectionRegulation
    {
        $stmt = $this->pdo->prepare('SELECT * FROM inspection_regulations WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? self::hydrate($row) : null;
    }

    public function findAll(bool $onlyActive = false): array
    {
        $rows = $this->pdo->query('SELECT * FROM inspection_regulations' . ($onlyActive ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order, code')->fetchAll(PDO::FETCH_ASSOC);

        return array_map(self::hydrate(...), $rows);
    }

    public function isUsed(string $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM inspection_type_regulations WHERE regulation_id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }

    public function delete(string $id): void
    {
        $this->pdo->prepare('DELETE FROM inspection_regulations WHERE id = :id')->execute(['id' => $id]);
    }

    /** @param array<string, mixed> $row */
    private static function hydrate(array $row): InspectionRegulation
    {
        return new InspectionRegulation($row['id'], $row['code'], $row['title'], $row['url'], (bool) $row['is_active'], (int) $row['sort_order']);
    }
}
