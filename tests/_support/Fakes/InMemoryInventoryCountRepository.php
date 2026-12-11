<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\InventoryCount\InventoryCount;
use App\Domain\InventoryCount\InventoryCountItem;
use App\Domain\InventoryCount\InventoryCountRepositoryInterface;
use App\Domain\InventoryCount\InventoryCountScan;
use App\Domain\InventoryCount\InventoryCountStatus;

/** In-memory test double for InventoryCountRepositoryInterface. */
final class InMemoryInventoryCountRepository implements InventoryCountRepositoryInterface
{
    /** @var array<string, InventoryCount> */
    private array $counts = [];
    /** @var InventoryCountScan[] */
    private array $scans = [];
    /** @var array<string, InventoryCountItem> */
    private array $items = [];
    private int $defaultMonths = 12;

    public function save(InventoryCount $count): void
    {
        $this->counts[$count->id] = $count;
    }

    public function findById(string $id): ?InventoryCount
    {
        return $this->counts[$id] ?? null;
    }

    public function findOpenByWarehouse(string $warehouseId): ?InventoryCount
    {
        foreach ($this->counts as $count) {
            if ($count->warehouseId === $warehouseId && $count->isOpen()) {
                return $count;
            }
        }

        return null;
    }

    public function findAll(?InventoryCountStatus $status = null, ?int $limit = null, ?int $offset = null): array
    {
        $all = array_values(array_filter($this->counts, static fn (InventoryCount $c) => $status === null || $c->status === $status));
        usort($all, static fn (InventoryCount $a, InventoryCount $b) => $b->startedAt <=> $a->startedAt);

        return array_slice($all, (int) $offset, $limit);
    }

    public function countAll(?InventoryCountStatus $status = null): int
    {
        return count($this->findAll($status));
    }

    public function addScan(InventoryCountScan $scan): bool
    {
        if ($scan->clientScanId !== null) {
            foreach ($this->scans as $existing) {
                if ($existing->inventoryCountId === $scan->inventoryCountId && $existing->clientScanId === $scan->clientScanId) {
                    return false;
                }
            }
        }
        $this->scans[] = $scan;

        return true;
    }

    public function findScans(string $inventoryCountId): array
    {
        return array_values(array_filter($this->scans, static fn (InventoryCountScan $s) => $s->inventoryCountId === $inventoryCountId));
    }

    public function replaceItems(string $inventoryCountId, array $items): void
    {
        $this->items = array_filter($this->items, static fn (InventoryCountItem $i) => $i->inventoryCountId !== $inventoryCountId);
        foreach ($items as $item) {
            $this->items[$item->id] = $item;
        }
    }

    public function findItems(string $inventoryCountId): array
    {
        return array_values(array_filter($this->items, static fn (InventoryCountItem $i) => $i->inventoryCountId === $inventoryCountId));
    }

    public function saveItem(InventoryCountItem $item): void
    {
        $this->items[$item->id] = $item;
    }

    public function defaultNotSeenMonths(): int
    {
        return $this->defaultMonths;
    }

    public function saveDefaultNotSeenMonths(int $months): void
    {
        $this->defaultMonths = $months;
    }
}
