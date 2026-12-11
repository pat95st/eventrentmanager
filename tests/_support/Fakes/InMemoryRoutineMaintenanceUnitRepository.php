<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\RoutineMaintenance\CounterReading;
use App\Domain\RoutineMaintenance\MaintenanceCycle;
use App\Domain\RoutineMaintenance\MaintenanceRmaLink;
use App\Domain\RoutineMaintenance\RoutineMaintenanceUnitRepositoryInterface;
use App\Domain\RoutineMaintenance\UnitMaintenanceSettings;
use DateTimeImmutable;

final class InMemoryRoutineMaintenanceUnitRepository implements RoutineMaintenanceUnitRepositoryInterface
{
    /** @var array<string, UnitMaintenanceSettings> */
    public array $settings = [];
    /** @var array<string, CounterReading> */
    public array $readings = [];
    /** @var array<string, MaintenanceCycle> */
    public array $cycles = [];
    /** @var array<string, MaintenanceRmaLink> */
    public array $links = [];
    /** @var array<string, list<DateTimeImmutable>> unit id => return timestamps */
    public array $returns = [];
    /** @var array<string, true> */
    public array $confirmations = [];
    /** @var list<array{inventoryNumberId: string, number: string, articleId: string, articleLabel: string}> */
    public array $unitsWithAssignments = [];

    public function settingsFor(string $inventoryNumberId): UnitMaintenanceSettings
    {
        return $this->settings[$inventoryNumberId] ?? UnitMaintenanceSettings::none($inventoryNumberId);
    }

    public function saveSettings(UnitMaintenanceSettings $settings): void
    {
        $this->settings[$settings->inventoryNumberId] = $settings;
    }

    public function readings(string $inventoryNumberId, ?string $counterId = null): array
    {
        $readings = array_values(array_filter(
            $this->readings,
            static fn (CounterReading $r) => $r->inventoryNumberId === $inventoryNumberId && ($counterId === null || $r->counterId === $counterId),
        ));
        usort($readings, static fn ($a, $b) => $a->recordedAt <=> $b->recordedAt);

        return $readings;
    }

    public function findReading(string $id): ?CounterReading
    {
        return $this->readings[$id] ?? null;
    }

    public function saveReading(CounterReading $reading): void
    {
        $this->readings[$reading->id] = $reading;
    }

    public function deleteReading(string $id): void
    {
        unset($this->readings[$id]);
    }

    public function readingsForIssuedItem(string $issuedItemId): array
    {
        return array_values(array_filter($this->readings, static fn ($r) => $r->issuedItemId === $issuedItemId));
    }

    public function findCycle(string $inventoryNumberId, string $templateId): ?MaintenanceCycle
    {
        return $this->cycles[$inventoryNumberId . '|' . $templateId] ?? null;
    }

    public function saveCycle(MaintenanceCycle $cycle): void
    {
        $this->cycles[$cycle->inventoryNumberId . '|' . $cycle->templateId] = $cycle;
    }

    public function rmaLinksForUnit(string $inventoryNumberId): array
    {
        $links = array_values(array_filter($this->links, static fn ($l) => $l->inventoryNumberId === $inventoryNumberId));
        usort($links, static fn ($a, $b) => $b->createdAt <=> $a->createdAt);

        return $links;
    }

    public function findRmaLink(string $rmaId): ?MaintenanceRmaLink
    {
        return $this->links[$rmaId] ?? null;
    }

    public function openRmaLinks(): array
    {
        return array_values(array_filter($this->links, static fn ($l) => $l->completedAt === null));
    }

    public function saveRmaLink(MaintenanceRmaLink $link): void
    {
        $this->links[$link->rmaId] = $link;
    }

    public function countReturnsSince(string $inventoryNumberId, DateTimeImmutable $since): int
    {
        return count(array_filter($this->returns[$inventoryNumberId] ?? [], static fn ($at) => $at > $since));
    }

    public function isConfirmed(string $rentalId, string $inventoryNumberId, string $templateId): bool
    {
        return isset($this->confirmations[$rentalId . '|' . $inventoryNumberId . '|' . $templateId]);
    }

    public function saveConfirmation(string $rentalId, string $inventoryNumberId, string $templateId, ?string $userId, DateTimeImmutable $at): void
    {
        $this->confirmations[$rentalId . '|' . $inventoryNumberId . '|' . $templateId] = true;
    }

    public function unitsWithAssignments(?string $articleId = null): array
    {
        return array_values(array_filter($this->unitsWithAssignments, static fn ($u) => $articleId === null || $u['articleId'] === $articleId));
    }
}
