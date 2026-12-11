<?php

declare(strict_types=1);

namespace App\Domain\InventoryCount;

use DateTimeImmutable;

/** Reads the unit states the inventory count needs (target list, scans, "last seen"). */
interface InventoryCountReadModelInterface
{
    public const SOURCE_COUNT = 'inventur';
    public const SOURCE_ISSUE = 'ausgabe';
    public const SOURCE_RETURN = 'rueckgabe';
    public const SOURCE_REPAIR = 'reparatur';
    public const SOURCE_CREATED = 'erfassung';

    /**
     * Target list: units whose home warehouse is the given one and that are
     * neither retired nor sold.
     *
     * @return InventoryUnitSnapshot[]
     */
    public function expectedUnits(string $warehouseId): array;

    /**
     * @param string[] $ids
     * @return array<string, InventoryUnitSnapshot> id => snapshot
     */
    public function unitsByIds(array $ids): array;

    /** Resolves a scanned code (the unit number printed as Code 128) to a unit id. */
    public function findUnitIdByCode(string $code): ?string;

    /**
     * Active units (not retired, not sold) last seen before the cut-off,
     * oldest first, optionally limited to one warehouse ('' = without home warehouse).
     *
     * @return InventoryUnitSnapshot[]
     */
    public function notSeenSince(DateTimeImmutable $cutoff, ?string $warehouseId = null): array;
}
