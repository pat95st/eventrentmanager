<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

interface InspectionRepositoryInterface
{
    /** Saves the inspection and replaces its values. */
    public function save(Inspection $inspection): void;

    public function findById(string $id): ?Inspection;

    /** @return Inspection[] newest first (inspected_at, then created_at) */
    public function findByInventoryNumber(string $inventoryNumberId, ?string $inspectionTypeId = null): array;

    /**
     * Newest inspection per unit and type.
     *
     * @param string[] $inventoryNumberIds empty = all units
     * @return array<string, array<string, Inspection>> inventory number id => (type id => inspection)
     */
    public function latestByUnits(array $inventoryNumberIds): array;

    /**
     * Most recently recorded inspections, optionally filtered by type and
     * by inventory number / article name.
     *
     * @return list<array{inspection: Inspection, inventoryNumber: string, articleLabel: string}>
     */
    public function findRecent(int $limit, ?string $inspectionTypeId = null, ?string $search = null): array;

    public function delete(string $id): void;

    public function addAttachment(InspectionAttachment $attachment): void;

    /** @return InspectionAttachment[] */
    public function findAttachments(string $inspectionId): array;

    public function findAttachment(string $id): ?InspectionAttachment;

    public function deleteAttachment(string $id): void;
}
