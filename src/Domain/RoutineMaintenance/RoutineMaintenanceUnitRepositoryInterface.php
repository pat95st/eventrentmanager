<?php

declare(strict_types=1);

namespace App\Domain\RoutineMaintenance;

use DateTimeImmutable;

/** Per unit data of routine maintenance: settings, counter readings, cycles, generated RMAs and confirmations at issue. */
interface RoutineMaintenanceUnitRepositoryInterface
{
    public function settingsFor(string $inventoryNumberId): UnitMaintenanceSettings;

    public function saveSettings(UnitMaintenanceSettings $settings): void;

    /** @return CounterReading[] oldest first; all counters when $counterId is null */
    public function readings(string $inventoryNumberId, ?string $counterId = null): array;

    public function findReading(string $id): ?CounterReading;

    public function saveReading(CounterReading $reading): void;

    public function deleteReading(string $id): void;

    /** @return CounterReading[] readings recorded with the return of an issued item */
    public function readingsForIssuedItem(string $issuedItemId): array;

    public function findCycle(string $inventoryNumberId, string $templateId): ?MaintenanceCycle;

    public function saveCycle(MaintenanceCycle $cycle): void;

    /** @return MaintenanceRmaLink[] newest first */
    public function rmaLinksForUnit(string $inventoryNumberId): array;

    public function findRmaLink(string $rmaId): ?MaintenanceRmaLink;

    /** @return MaintenanceRmaLink[] links whose maintenance is not completed yet */
    public function openRmaLinks(): array;

    public function saveRmaLink(MaintenanceRmaLink $link): void;

    /** Returns of the unit from rentals after $since (rentals counter of a cycle). */
    public function countReturnsSince(string $inventoryNumberId, DateTimeImmutable $since): int;

    public function isConfirmed(string $rentalId, string $inventoryNumberId, string $templateId): bool;

    public function saveConfirmation(string $rentalId, string $inventoryNumberId, string $templateId, ?string $userId, DateTimeImmutable $at): void;

    /**
     * Not retired, not sold units of active articles that have routine
     * maintenances assigned.
     *
     * @return list<array{inventoryNumberId: string, number: string, articleId: string, articleLabel: string}>
     */
    public function unitsWithAssignments(?string $articleId = null): array;
}
