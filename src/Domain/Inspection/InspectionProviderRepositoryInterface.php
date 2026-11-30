<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

interface InspectionProviderRepositoryInterface
{
    public function save(InspectionProvider $provider): void;

    public function findById(string $id): ?InspectionProvider;

    /** @return InspectionProvider[] ordered by name */
    public function findAll(bool $onlyActive = false): array;

    public function isUsed(string $id): bool;

    public function delete(string $id): void;
}
