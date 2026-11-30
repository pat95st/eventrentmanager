<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\ElectricalInspection\ElectricalInspection;
use App\Domain\ElectricalInspection\ElectricalInspectionRepositoryInterface;
use App\Domain\Inspection\Inspection;
use App\Domain\Inspection\InspectionRepositoryInterface;
use App\Domain\Inspection\InspectionType;
use App\Domain\Inspection\InspectionTypeRepositoryInterface;

/**
 * Maps inspections of the shipped type "Elektroprüfung" to the former
 * ElectricalInspection format via the legacy keys of its fields
 * (deprecated /api/v1/electrical-inspections, migration 190).
 */
final class LegacyElectricalInspectionRepository implements ElectricalInspectionRepositoryInterface
{
    private ?InspectionType $type = null;
    private bool $typeLoaded = false;

    public function __construct(
        private readonly InspectionRepositoryInterface $inspections,
        private readonly InspectionTypeRepositoryInterface $types,
    ) {
    }

    public function findById(string $id): ?ElectricalInspection
    {
        $inspection = $this->inspections->findById($id);
        $type = $this->type();

        return $inspection !== null && $type !== null && $inspection->inspectionTypeId === $type->id ? $this->map($inspection) : null;
    }

    public function findByInventoryNumber(string $inventoryNumberId): array
    {
        $type = $this->type();
        if ($type === null) {
            return [];
        }

        return array_map($this->map(...), $this->inspections->findByInventoryNumber($inventoryNumberId, $type->id));
    }

    public function findLatestByInventoryNumber(string $inventoryNumberId): ?ElectricalInspection
    {
        return $this->findByInventoryNumber($inventoryNumberId)[0] ?? null;
    }

    public function countByInventoryNumber(string $inventoryNumberId): int
    {
        return count($this->findByInventoryNumber($inventoryNumberId));
    }

    public function findRecent(int $limit, ?string $search = null): array
    {
        $type = $this->type();
        if ($type === null) {
            return [];
        }

        return array_map(fn (array $row) => $this->map($row['inspection']), $this->inspections->findRecent($limit, $type->id, $search));
    }

    private function type(): ?InspectionType
    {
        if (!$this->typeLoaded) {
            $this->type = $this->types->findBySystemKey(InspectionType::SYSTEM_ELECTRICAL);
            $this->typeLoaded = true;
        }

        return $this->type;
    }

    private function map(Inspection $inspection): ElectricalInspection
    {
        $byKey = [];
        foreach ($this->type()?->fields ?? [] as $field) {
            if ($field->legacyKey !== null) {
                $byKey[$field->legacyKey] = $inspection->valueForField($field->id)?->value;
            }
        }
        $months = $inspection->intervalMonths ?? 12;

        return new ElectricalInspection(
            id: $inspection->id,
            inventoryNumberId: $inspection->inventoryNumberId,
            inspectedAt: $inspection->inspectedAt,
            validityYears: max(1, intdiv($months, 12)),
            passed: $inspection->passed,
            inspector: $inspection->inspectorName,
            protectiveConductorResistanceOhm: $byKey['protective_conductor_resistance_ohm'] ?? null,
            insulationResistanceMohm: $byKey['insulation_resistance_mohm'] ?? null,
            protectiveConductorCurrentMa: $byKey['protective_conductor_current_ma'] ?? null,
            touchCurrentMa: $byKey['touch_current_ma'] ?? null,
            notes: $inspection->notes,
            createdAt: $inspection->createdAt,
            updatedAt: $inspection->updatedAt,
        );
    }
}
