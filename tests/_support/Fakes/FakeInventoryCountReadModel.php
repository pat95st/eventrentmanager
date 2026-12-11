<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\InventoryCount\InventoryCountReadModelInterface;
use App\Domain\InventoryCount\InventoryUnitSnapshot;
use DateTimeImmutable;

/** Read model over a fixed set of unit snapshots (replace them to simulate state changes). */
final class FakeInventoryCountReadModel implements InventoryCountReadModelInterface
{
    /** @var array<string, InventoryUnitSnapshot> */
    public array $units = [];

    public function put(InventoryUnitSnapshot $unit): void
    {
        $this->units[$unit->id] = $unit;
    }

    public function expectedUnits(string $warehouseId): array
    {
        return array_values(array_filter($this->units, static fn (InventoryUnitSnapshot $u) => $u->warehouseId === $warehouseId && !$u->retired && !$u->sold));
    }

    public function unitsByIds(array $ids): array
    {
        return array_intersect_key($this->units, array_flip($ids));
    }

    public function findUnitIdByCode(string $code): ?string
    {
        foreach ($this->units as $unit) {
            if (strtoupper($unit->number) === $code) {
                return $unit->id;
            }
        }

        return null;
    }

    public function notSeenSince(DateTimeImmutable $cutoff, ?string $warehouseId = null): array
    {
        return array_values(array_filter($this->units, static fn (InventoryUnitSnapshot $u) => !$u->retired && !$u->sold
            && ($warehouseId === null || ($warehouseId === '' ? $u->warehouseId === null : $u->warehouseId === $warehouseId))
            && ($u->lastSeenAt === null || $u->lastSeenAt < $cutoff)));
    }
}
