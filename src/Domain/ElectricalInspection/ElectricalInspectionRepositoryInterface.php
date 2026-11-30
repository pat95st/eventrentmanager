<?php

declare(strict_types=1);

namespace App\Domain\ElectricalInspection;

/**
 * Read-only view of the inspections of the shipped type "Elektroprüfung" in
 * the former format, for the deprecated /api/v1/electrical-inspections
 * endpoints (migration 190; see App\Domain\Inspection for the current model).
 */
interface ElectricalInspectionRepositoryInterface
{
    public function findById(string $id): ?ElectricalInspection;

    /** @return ElectricalInspection[] neueste zuerst (nach inspected_at, dann created_at) */
    public function findByInventoryNumber(string $inventoryNumberId): array;

    /** Jüngste erfasste Prüfung einer Inventurnummer, oder null wenn noch keine erfasst wurde. */
    public function findLatestByInventoryNumber(string $inventoryNumberId): ?ElectricalInspection;

    public function countByInventoryNumber(string $inventoryNumberId): int;

    /**
     * Zuletzt erfasste Prüfungen aller Geräte (neueste zuerst), optional
     * gefiltert nach Inventurnummer oder Artikelname.
     *
     * @return ElectricalInspection[]
     */
    public function findRecent(int $limit, ?string $search = null): array;
}
