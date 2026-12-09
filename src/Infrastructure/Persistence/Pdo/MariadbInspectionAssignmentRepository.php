<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Inspection\InspectionAssignmentRepositoryInterface;
use PDO;

final class MariadbInspectionAssignmentRepository implements InspectionAssignmentRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function forArticle(string $articleId): array
    {
        return $this->forArticles([$articleId])[$articleId] ?? [];
    }

    public function forArticles(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $result = [];
        foreach (array_chunk(array_values(array_unique($articleIds)), 500) as $chunk) {
            $stmt = $this->pdo->prepare(
                'SELECT ait.article_id, ait.inspection_type_id, ait.interval_months
                 FROM article_inspection_types ait
                 JOIN inspection_types t ON t.id = ait.inspection_type_id
                 WHERE ait.article_id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')
                 ORDER BY t.sort_order, t.name'
            );
            $stmt->execute($chunk);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $result[$row['article_id']][$row['inspection_type_id']] = $row['interval_months'] !== null ? (int) $row['interval_months'] : null;
            }
        }

        return $result;
    }

    public function setForArticle(string $articleId, array $assignments): void
    {
        $this->pdo->prepare('DELETE FROM article_inspection_types WHERE article_id = :id')->execute(['id' => $articleId]);
        $insert = $this->pdo->prepare('INSERT INTO article_inspection_types (article_id, inspection_type_id, interval_months) VALUES (:article, :type, :interval)');
        foreach ($assignments as $typeId => $interval) {
            $insert->execute(['article' => $articleId, 'type' => $typeId, 'interval' => $interval]);
        }
    }

    public function forCableType(string $cableTypeId): array
    {
        return $this->allCableTypes()[$cableTypeId] ?? [];
    }

    public function allCableTypes(): array
    {
        $result = [];
        foreach ($this->pdo->query('SELECT cable_type_id, inspection_type_id FROM cable_type_inspection_types')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $result[$row['cable_type_id']][] = $row['inspection_type_id'];
        }

        return $result;
    }

    public function setForCableType(string $cableTypeId, array $inspectionTypeIds): void
    {
        $this->pdo->prepare('DELETE FROM cable_type_inspection_types WHERE cable_type_id = :id')->execute(['id' => $cableTypeId]);
        $insert = $this->pdo->prepare('INSERT INTO cable_type_inspection_types (cable_type_id, inspection_type_id) VALUES (:cable, :type)');
        foreach (array_unique($inspectionTypeIds) as $typeId) {
            $insert->execute(['cable' => $cableTypeId, 'type' => $typeId]);
        }
    }

    public function unitsRequiringInspection(?string $inspectionTypeId = null): array
    {
        $sql = 'SELECT n.id AS inventory_number_id, n.number, a.id AS article_id, a.name AS article_name, a.protection_class,
                       m.name AS manufacturer_name, m.is_generic AS manufacturer_generic,
                       ait.inspection_type_id, ait.interval_months
                FROM article_inspection_types ait
                JOIN inspection_types t ON t.id = ait.inspection_type_id AND t.is_active = 1
                JOIN articles a ON a.id = ait.article_id AND a.is_active = 1
                JOIN inventory_numbers n ON n.article_id = a.id
                LEFT JOIN manufacturers m ON m.id = a.manufacturer_id
                LEFT JOIN sales s ON s.inventory_number_id = n.id
                WHERE s.id IS NULL AND n.retired_at IS NULL';
        $params = [];
        if ($inspectionTypeId !== null) {
            $sql .= ' AND ait.inspection_type_id = :type';
            $params['type'] = $inspectionTypeId;
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY n.number, t.sort_order');
        $stmt->execute($params);

        return array_map(static fn (array $row) => [
            'inventoryNumberId' => (string) $row['inventory_number_id'],
            'number' => (string) $row['number'],
            'articleId' => (string) $row['article_id'],
            'articleLabel' => MariadbInspectionRepository::articleLabel($row['article_name'], $row['manufacturer_name'], (bool) $row['manufacturer_generic']),
            'protectionClass' => $row['protection_class'],
            'inspectionTypeId' => (string) $row['inspection_type_id'],
            'intervalOverride' => $row['interval_months'] !== null ? (int) $row['interval_months'] : null,
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }
}
