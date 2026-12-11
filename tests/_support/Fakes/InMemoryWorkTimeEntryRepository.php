<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\Costing\WorkTimeEntry;
use App\Domain\Costing\WorkTimeEntryRepositoryInterface;

final class InMemoryWorkTimeEntryRepository implements WorkTimeEntryRepositoryInterface
{
    /** @var array<string, WorkTimeEntry> */
    private array $entries = [];

    public function findById(string $id): ?WorkTimeEntry
    {
        return $this->entries[$id] ?? null;
    }

    public function findByRental(string $rentalId): array
    {
        return array_values(array_filter($this->entries, static fn (WorkTimeEntry $e) => $e->rentalId === $rentalId));
    }

    public function save(WorkTimeEntry $entry): void
    {
        $this->entries[$entry->id] = $entry;
    }

    public function delete(string $id): void
    {
        unset($this->entries[$id]);
    }
}
