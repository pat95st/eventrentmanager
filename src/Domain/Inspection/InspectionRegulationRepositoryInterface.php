<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

interface InspectionRegulationRepositoryInterface
{
    public function save(InspectionRegulation $regulation): void;

    public function findById(string $id): ?InspectionRegulation;

    /** @return InspectionRegulation[] */
    public function findAll(bool $onlyActive = false): array;

    public function isUsed(string $id): bool;

    public function delete(string $id): void;
}
