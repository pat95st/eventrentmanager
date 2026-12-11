<?php

declare(strict_types=1);

namespace App\Domain\InventoryCount;

interface InventoryCountRepositoryInterface
{
    public function save(InventoryCount $count): void;

    public function findById(string $id): ?InventoryCount;

    public function findOpenByWarehouse(string $warehouseId): ?InventoryCount;

    /** @return InventoryCount[] newest first */
    public function findAll(?InventoryCountStatus $status = null, ?int $limit = null, ?int $offset = null): array;

    public function countAll(?InventoryCountStatus $status = null): int;

    /** Stores a scan; returns false if a scan with the same clientScanId already exists in this count. */
    public function addScan(InventoryCountScan $scan): bool;

    /** @return InventoryCountScan[] oldest first */
    public function findScans(string $inventoryCountId): array;

    /** @param InventoryCountItem[] $items replaces all stored items of the count */
    public function replaceItems(string $inventoryCountId, array $items): void;

    /** @return InventoryCountItem[] */
    public function findItems(string $inventoryCountId): array;

    public function saveItem(InventoryCountItem $item): void;

    /** Global default for "not seen for X months" (pre-filled when starting a count). */
    public function defaultNotSeenMonths(): int;

    public function saveDefaultNotSeenMonths(int $months): void;
}
