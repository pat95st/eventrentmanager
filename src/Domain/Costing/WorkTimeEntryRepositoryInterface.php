<?php

declare(strict_types=1);

namespace App\Domain\Costing;

interface WorkTimeEntryRepositoryInterface
{
    public function findById(string $id): ?WorkTimeEntry;

    /** @return WorkTimeEntry[] sorted by date and creation */
    public function findByRental(string $rentalId): array;

    public function save(WorkTimeEntry $entry): void;

    public function delete(string $id): void;
}
