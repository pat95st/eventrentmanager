<?php

declare(strict_types=1);

namespace App\Domain\InventoryCount;

use DateTimeImmutable;

/**
 * One row of the reconciliation. Computed live while the count is open and
 * stored when it is closed; the resolution fields record what was done with
 * the row afterwards (written off, relocated, assigned, reinstated).
 */
final class InventoryCountItem
{
    public const RESOLVED_WRITTEN_OFF = 'ausgebucht';
    public const RESOLVED_RELOCATED = 'umgebucht';
    public const RESOLVED_ASSIGNED = 'zugeordnet';
    public const RESOLVED_REINSTATED = 'storniert';

    public function __construct(
        public readonly string $id,
        public readonly string $inventoryCountId,
        public readonly InventoryCountItemCategory $category,
        public readonly ?string $inventoryNumberId,
        public readonly string $code, // unit number or the scanned unknown code
        public readonly ?string $articleLabel,
        public readonly ?DateTimeImmutable $lastSeenAt,
        public readonly ?string $absenceReason, // InventoryUnitSnapshot::ABSENT_* for ExpectedAbsent/Inconsistent
        public readonly ?string $expectedWarehouseId,
        public readonly ?string $expectedWarehouseName,
        public ?string $resolution = null,
        public ?DateTimeImmutable $resolvedAt = null,
        public ?string $resolvedByName = null,
    ) {
    }

    public function isResolved(): bool
    {
        return $this->resolution !== null;
    }

    /** Missing and not seen since the cut-off: preselected for the write-off. */
    public function isStale(DateTimeImmutable $cutoff): bool
    {
        return $this->category === InventoryCountItemCategory::Missing
            && ($this->lastSeenAt === null || $this->lastSeenAt < $cutoff);
    }

    public function resolve(string $resolution, DateTimeImmutable $at, ?string $byName): void
    {
        $this->resolution = $resolution;
        $this->resolvedAt = $at;
        $this->resolvedByName = $byName;
    }
}
