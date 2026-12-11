<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\InventoryCount\InventoryCount;
use App\Domain\InventoryCount\InventoryCountItem;
use App\Domain\InventoryCount\InventoryCountItemCategory;
use App\Domain\InventoryCount\InventoryCountRepositoryInterface;
use App\Domain\InventoryCount\InventoryCountScan;
use App\Domain\InventoryCount\InventoryCountStatus;
use DateTimeImmutable;
use PDO;
use PDOException;

final class MariadbInventoryCountRepository implements InventoryCountRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(InventoryCount $count): void
    {
        $this->pdo->prepare(
            'INSERT INTO inventory_counts (id, warehouse_id, warehouse_name, status, not_seen_months, note, started_at, started_by_user_id, started_by_name, closed_at, closed_by_user_id, closed_by_name)
             VALUES (:id, :warehouse_id, :warehouse_name, :status, :months, :note, :started_at, :started_by_user_id, :started_by_name, :closed_at, :closed_by_user_id, :closed_by_name)
             ON DUPLICATE KEY UPDATE warehouse_id = VALUES(warehouse_id), status = VALUES(status), closed_at = VALUES(closed_at),
                 closed_by_user_id = VALUES(closed_by_user_id), closed_by_name = VALUES(closed_by_name)'
        )->execute([
            'id' => $count->id,
            'warehouse_id' => $count->warehouseId,
            'warehouse_name' => $count->warehouseName,
            'status' => $count->status->value,
            'months' => $count->notSeenMonths,
            'note' => $count->note,
            'started_at' => $count->startedAt->format('Y-m-d H:i:s'),
            'started_by_user_id' => $count->startedByUserId,
            'started_by_name' => $count->startedByName,
            'closed_at' => $count->closedAt?->format('Y-m-d H:i:s'),
            'closed_by_user_id' => $count->closedByUserId,
            'closed_by_name' => $count->closedByName,
        ]);
    }

    public function findById(string $id): ?InventoryCount
    {
        $stmt = $this->pdo->prepare('SELECT * FROM inventory_counts WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->hydrate($row) : null;
    }

    public function findOpenByWarehouse(string $warehouseId): ?InventoryCount
    {
        $stmt = $this->pdo->prepare("SELECT * FROM inventory_counts WHERE warehouse_id = :warehouse AND status = 'offen' LIMIT 1");
        $stmt->execute(['warehouse' => $warehouseId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->hydrate($row) : null;
    }

    public function findAll(?InventoryCountStatus $status = null, ?int $limit = null, ?int $offset = null): array
    {
        $sql = 'SELECT * FROM inventory_counts';
        $params = [];
        if ($status !== null) {
            $sql .= ' WHERE status = :status';
            $params['status'] = $status->value;
        }
        $sql .= ' ORDER BY started_at DESC';
        if ($limit !== null) {
            $sql .= ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, (int) $offset);
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map($this->hydrate(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function countAll(?InventoryCountStatus $status = null): int
    {
        if ($status === null) {
            return (int) $this->pdo->query('SELECT COUNT(*) FROM inventory_counts')->fetchColumn();
        }
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM inventory_counts WHERE status = :status');
        $stmt->execute(['status' => $status->value]);

        return (int) $stmt->fetchColumn();
    }

    public function addScan(InventoryCountScan $scan): bool
    {
        try {
            $this->pdo->prepare(
                'INSERT INTO inventory_count_scans (id, inventory_count_id, code, inventory_number_id, client_scan_id, scanned_at, received_at, user_id, user_name)
                 VALUES (:id, :count, :code, :unit, :client, :scanned_at, :received_at, :user_id, :user_name)'
            )->execute([
                'id' => $scan->id,
                'count' => $scan->inventoryCountId,
                'code' => $scan->code,
                'unit' => $scan->inventoryNumberId,
                'client' => $scan->clientScanId,
                'scanned_at' => $scan->scannedAt->format('Y-m-d H:i:s'),
                'received_at' => $scan->receivedAt->format('Y-m-d H:i:s'),
                'user_id' => $scan->userId,
                'user_name' => $scan->userName,
            ]);
        } catch (PDOException $e) {
            // Duplicate (inventory_count_id, client_scan_id): the offline queue was sent twice.
            if ($scan->clientScanId !== null && ($e->errorInfo[1] ?? null) === 1062) {
                return false;
            }

            throw $e;
        }

        return true;
    }

    public function findScans(string $inventoryCountId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM inventory_count_scans WHERE inventory_count_id = :id ORDER BY scanned_at ASC, received_at ASC');
        $stmt->execute(['id' => $inventoryCountId]);

        return array_map(static fn (array $row) => new InventoryCountScan(
            id: (string) $row['id'],
            inventoryCountId: (string) $row['inventory_count_id'],
            code: (string) $row['code'],
            inventoryNumberId: $row['inventory_number_id'] !== null ? (string) $row['inventory_number_id'] : null,
            clientScanId: $row['client_scan_id'] !== null ? (string) $row['client_scan_id'] : null,
            scannedAt: new DateTimeImmutable((string) $row['scanned_at']),
            receivedAt: new DateTimeImmutable((string) $row['received_at']),
            userId: $row['user_id'] !== null ? (string) $row['user_id'] : null,
            userName: $row['user_name'] !== null ? (string) $row['user_name'] : null,
        ), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function replaceItems(string $inventoryCountId, array $items): void
    {
        $started = !$this->pdo->inTransaction() && $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM inventory_count_items WHERE inventory_count_id = :id')->execute(['id' => $inventoryCountId]);
            foreach ($items as $item) {
                $this->saveItem($item);
            }
            if ($started) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($started) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    public function findItems(string $inventoryCountId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM inventory_count_items WHERE inventory_count_id = :id');
        $stmt->execute(['id' => $inventoryCountId]);
        $items = array_map(static fn (array $row) => new InventoryCountItem(
            id: (string) $row['id'],
            inventoryCountId: (string) $row['inventory_count_id'],
            category: InventoryCountItemCategory::from((string) $row['category']),
            inventoryNumberId: $row['inventory_number_id'] !== null ? (string) $row['inventory_number_id'] : null,
            code: (string) $row['code'],
            articleLabel: $row['article_label'] !== null ? (string) $row['article_label'] : null,
            lastSeenAt: $row['last_seen_at'] !== null ? new DateTimeImmutable((string) $row['last_seen_at']) : null,
            absenceReason: $row['absence_reason'] !== null ? (string) $row['absence_reason'] : null,
            expectedWarehouseId: $row['expected_warehouse_id'] !== null ? (string) $row['expected_warehouse_id'] : null,
            expectedWarehouseName: $row['expected_warehouse_name'] !== null ? (string) $row['expected_warehouse_name'] : null,
            resolution: $row['resolution'] !== null ? (string) $row['resolution'] : null,
            resolvedAt: $row['resolved_at'] !== null ? new DateTimeImmutable((string) $row['resolved_at']) : null,
            resolvedByName: $row['resolved_by_name'] !== null ? (string) $row['resolved_by_name'] : null,
        ), $stmt->fetchAll(PDO::FETCH_ASSOC));
        $order = array_flip(array_map(static fn (InventoryCountItemCategory $c) => $c->value, InventoryCountItemCategory::ordered()));
        usort($items, static fn (InventoryCountItem $a, InventoryCountItem $b) => [$order[$a->category->value], $a->code] <=> [$order[$b->category->value], $b->code]);

        return $items;
    }

    public function saveItem(InventoryCountItem $item): void
    {
        $this->pdo->prepare(
            'INSERT INTO inventory_count_items (id, inventory_count_id, category, inventory_number_id, code, article_label, last_seen_at, absence_reason, expected_warehouse_id, expected_warehouse_name, resolution, resolved_at, resolved_by_name)
             VALUES (:id, :count, :category, :unit, :code, :label, :last_seen_at, :absence, :expected_id, :expected_name, :resolution, :resolved_at, :resolved_by)
             ON DUPLICATE KEY UPDATE resolution = VALUES(resolution), resolved_at = VALUES(resolved_at), resolved_by_name = VALUES(resolved_by_name)'
        )->execute([
            'id' => $item->id,
            'count' => $item->inventoryCountId,
            'category' => $item->category->value,
            'unit' => $item->inventoryNumberId,
            'code' => mb_substr($item->code, 0, 255),
            'label' => $item->articleLabel !== null ? mb_substr($item->articleLabel, 0, 500) : null,
            'last_seen_at' => $item->lastSeenAt?->format('Y-m-d H:i:s'),
            'absence' => $item->absenceReason,
            'expected_id' => $item->expectedWarehouseId,
            'expected_name' => $item->expectedWarehouseName,
            'resolution' => $item->resolution,
            'resolved_at' => $item->resolvedAt?->format('Y-m-d H:i:s'),
            'resolved_by' => $item->resolvedByName,
        ]);
    }

    public function defaultNotSeenMonths(): int
    {
        $value = $this->pdo->query('SELECT default_not_seen_months FROM inventory_count_settings WHERE id = 1')->fetchColumn();

        return $value !== false ? max(1, (int) $value) : 12;
    }

    public function saveDefaultNotSeenMonths(int $months): void
    {
        $this->pdo->prepare(
            'INSERT INTO inventory_count_settings (id, default_not_seen_months) VALUES (1, :months)
             ON DUPLICATE KEY UPDATE default_not_seen_months = VALUES(default_not_seen_months)'
        )->execute(['months' => $months]);
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): InventoryCount
    {
        return new InventoryCount(
            id: (string) $row['id'],
            warehouseId: $row['warehouse_id'] !== null ? (string) $row['warehouse_id'] : null,
            warehouseName: (string) $row['warehouse_name'],
            status: InventoryCountStatus::tryFrom((string) $row['status']) ?? InventoryCountStatus::Abgebrochen,
            notSeenMonths: (int) $row['not_seen_months'],
            note: $row['note'] !== null ? (string) $row['note'] : null,
            startedAt: new DateTimeImmutable((string) $row['started_at']),
            startedByUserId: $row['started_by_user_id'] !== null ? (string) $row['started_by_user_id'] : null,
            startedByName: $row['started_by_name'] !== null ? (string) $row['started_by_name'] : null,
            closedAt: $row['closed_at'] !== null ? new DateTimeImmutable((string) $row['closed_at']) : null,
            closedByUserId: $row['closed_by_user_id'] !== null ? (string) $row['closed_by_user_id'] : null,
            closedByName: $row['closed_by_name'] !== null ? (string) $row['closed_by_name'] : null,
        );
    }
}
