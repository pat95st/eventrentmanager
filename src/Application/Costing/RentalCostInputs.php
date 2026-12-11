<?php

declare(strict_types=1);

namespace App\Application\Costing;

use App\Domain\Costing\RentalExtraCost;
use App\Domain\Costing\WorkTimeEntry;

/**
 * Work times and manual extra costs of an event (migration 203) for the
 * boxes on the event page. $technicians lists the confirmed/assigned
 * technicians (and users who still have entries) with their planned days.
 */
final class RentalCostInputs
{
    /**
     * @param list<array{userId: string, name: string, isTechnician: bool, planDays: int, entries: list<WorkTimeEntry>}> $technicians
     * @param RentalExtraCost[] $extraCosts
     * @param list<array{id: string, label: string}> $receiptOptions recent receipts to link to an extra cost
     */
    public function __construct(
        public readonly string $rentalId,
        public readonly array $technicians,
        public readonly array $extraCosts,
        public readonly array $receiptOptions = [],
    ) {
    }

    /** @return list<array{userId: string, name: string, isTechnician: bool, planDays: int, entries: list<WorkTimeEntry>}> */
    public function rowsVisibleTo(string $userId, bool $all): array
    {
        return $all ? $this->technicians : array_values(array_filter($this->technicians, static fn (array $row) => $row['userId'] === $userId));
    }

    public function isTechnician(string $userId): bool
    {
        foreach ($this->technicians as $row) {
            if ($row['userId'] === $userId && $row['isTechnician']) {
                return true;
            }
        }

        return false;
    }

    public function findEntry(string $entryId): ?WorkTimeEntry
    {
        foreach ($this->technicians as $row) {
            foreach ($row['entries'] as $entry) {
                if ($entry->id === $entryId) {
                    return $entry;
                }
            }
        }

        return null;
    }
}
