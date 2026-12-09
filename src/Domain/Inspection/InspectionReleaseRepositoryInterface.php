<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

interface InspectionReleaseRepositoryInterface
{
    public function save(InspectionRelease $release): void;

    /**
     * @param string[] $inventoryNumberIds
     * @return array<string, InspectionRelease[]> inventory number id => releases, newest first
     */
    public function forUnits(array $inventoryNumberIds): array;

    /** @return InspectionRelease[] newest first */
    public function findByInventoryNumber(string $inventoryNumberId): array;
}
