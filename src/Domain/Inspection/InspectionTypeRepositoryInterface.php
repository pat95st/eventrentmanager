<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

interface InspectionTypeRepositoryInterface
{
    /** Saves the type with its regulation and right assignments (fields: see saveField()). */
    public function save(InspectionType $type): void;

    public function saveField(InspectionField $field): void;

    public function deleteField(string $fieldId): void;

    public function isFieldUsed(string $fieldId): bool;

    public function findById(string $id): ?InspectionType;

    public function findBySystemKey(string $systemKey): ?InspectionType;

    /** @return InspectionType[] ordered by sort order and name, with fields */
    public function findAll(bool $onlyActive = false): array;

    /** Whether inspections were recorded for the type or it is assigned to articles/cable types. */
    public function isUsed(string $id): bool;

    public function delete(string $id): void;
}
