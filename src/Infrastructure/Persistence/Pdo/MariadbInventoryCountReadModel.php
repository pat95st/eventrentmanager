<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\InventoryCount\InventoryCountReadModelInterface;
use App\Domain\InventoryCount\InventoryUnitSnapshot;
use DateTimeImmutable;
use PDO;

/**
 * Unit states for inventory counts. "Last seen" is derived (never stored)
 * from inventory scans, issues and returns of events and returns from an
 * external repair; without any of these the creation of the unit counts.
 * "In repair" = external RMA sent and not yet returned.
 */
final class MariadbInventoryCountReadModel implements InventoryCountReadModelInterface
{
    private const SELECT = "SELECT n.id, n.number, n.article_id, n.warehouse_id, n.retired_at, n.created_at,
               TRIM(CONCAT(COALESCE(m.name, ''), ' ', a.name)) AS article_label,
               w.name AS warehouse_name,
               EXISTS (SELECT 1 FROM sales s WHERE s.inventory_number_id = n.id) AS sold,
               EXISTS (SELECT 1 FROM rental_issued_items ri WHERE ri.inventory_number_id = n.id AND ri.returned_at IS NULL) AS issued,
               EXISTS (SELECT 1 FROM rmas r WHERE r.inventory_number_id = n.id AND r.kind = 'extern' AND r.sent_at IS NOT NULL AND r.returned_at IS NULL) AS in_repair,
               (SELECT MAX(sc.scanned_at) FROM inventory_count_scans sc WHERE sc.inventory_number_id = n.id) AS seen_count,
               (SELECT MAX(ri.issued_at) FROM rental_issued_items ri WHERE ri.inventory_number_id = n.id) AS seen_issue,
               (SELECT MAX(ri.returned_at) FROM rental_issued_items ri WHERE ri.inventory_number_id = n.id) AS seen_return,
               (SELECT MAX(r.returned_at) FROM rmas r WHERE r.inventory_number_id = n.id) AS seen_repair
        FROM inventory_numbers n
        JOIN articles a ON a.id = n.article_id
        LEFT JOIN manufacturers m ON m.id = a.manufacturer_id
        LEFT JOIN warehouses w ON w.id = n.warehouse_id";

    private const ACTIVE = 'n.retired_at IS NULL AND NOT EXISTS (SELECT 1 FROM sales s2 WHERE s2.inventory_number_id = n.id)';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function expectedUnits(string $warehouseId): array
    {
        $stmt = $this->pdo->prepare(self::SELECT . ' WHERE n.warehouse_id = :warehouse AND ' . self::ACTIVE . ' ORDER BY n.number ASC');
        $stmt->execute(['warehouse' => $warehouseId]);

        return array_map($this->hydrate(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function unitsByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }
        $result = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $placeholders = implode(', ', array_fill(0, count($chunk), '?'));
            $stmt = $this->pdo->prepare(self::SELECT . " WHERE n.id IN ($placeholders)");
            $stmt->execute($chunk);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $unit = $this->hydrate($row);
                $result[$unit->id] = $unit;
            }
        }

        return $result;
    }

    public function findUnitIdByCode(string $code): ?string
    {
        $stmt = $this->pdo->prepare('SELECT id FROM inventory_numbers WHERE number = :number');
        $stmt->execute(['number' => $code]);
        $id = $stmt->fetchColumn();

        return $id !== false ? (string) $id : null;
    }

    public function notSeenSince(DateTimeImmutable $cutoff, ?string $warehouseId = null): array
    {
        $sql = 'SELECT * FROM (' . self::SELECT . ' WHERE ' . self::ACTIVE;
        $params = [];
        if ($warehouseId === '') {
            $sql .= ' AND n.warehouse_id IS NULL';
        } elseif ($warehouseId !== null) {
            $sql .= ' AND n.warehouse_id = :warehouse';
            $params['warehouse'] = $warehouseId;
        }
        $sql .= ') u WHERE GREATEST(COALESCE(u.seen_count, u.created_at), COALESCE(u.seen_issue, u.created_at),
                    COALESCE(u.seen_return, u.created_at), COALESCE(u.seen_repair, u.created_at), u.created_at) < :cutoff';
        $params['cutoff'] = $cutoff->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $units = array_map($this->hydrate(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
        usort($units, static fn (InventoryUnitSnapshot $a, InventoryUnitSnapshot $b) => [$a->lastSeenAt, $a->number] <=> [$b->lastSeenAt, $b->number]);

        return $units;
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): InventoryUnitSnapshot
    {
        $lastSeen = new DateTimeImmutable((string) $row['created_at']);
        $source = self::SOURCE_CREATED;
        foreach (['seen_count' => self::SOURCE_COUNT, 'seen_issue' => self::SOURCE_ISSUE, 'seen_return' => self::SOURCE_RETURN, 'seen_repair' => self::SOURCE_REPAIR] as $column => $kind) {
            if ($row[$column] === null) {
                continue;
            }
            $at = new DateTimeImmutable((string) $row[$column]);
            if ($at > $lastSeen) {
                $lastSeen = $at;
                $source = $kind;
            }
        }

        return new InventoryUnitSnapshot(
            id: (string) $row['id'],
            number: (string) $row['number'],
            articleId: (string) $row['article_id'],
            articleLabel: (string) $row['article_label'],
            warehouseId: $row['warehouse_id'] !== null ? (string) $row['warehouse_id'] : null,
            warehouseName: $row['warehouse_name'] !== null ? (string) $row['warehouse_name'] : null,
            retired: $row['retired_at'] !== null,
            sold: (bool) $row['sold'],
            issued: (bool) $row['issued'],
            inRepair: (bool) $row['in_repair'],
            lastSeenAt: $lastSeen,
            lastSeenSource: $source,
        );
    }
}
