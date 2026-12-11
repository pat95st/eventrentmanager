<?php

declare(strict_types=1);

namespace App\Application\RoutineMaintenance;

use App\Domain\Exception\ValidationException;
use App\Domain\InventoryNumber\InventoryNumber;
use App\Domain\Rental\Rental;
use App\Domain\RoutineMaintenance\MaintenanceStatus;
use App\Domain\RoutineMaintenance\RoutineMaintenanceUnitRepositoryInterface;
use DateTimeImmutable;

/**
 * Routine maintenance at issue: a due maintenance (or an open maintenance
 * RMA) blocks the unit or has to be confirmed for the rental, depending on
 * the template; maintenances that are due soon are shown as a hint.
 */
final class RoutineMaintenanceIssueGate
{
    public function __construct(
        private readonly RoutineMaintenanceService $service,
        private readonly RoutineMaintenanceUnitRepositoryInterface $units,
    ) {
    }

    /**
     * @param InventoryNumber[] $units
     * @return array<string, list<array{state: UnitMaintenanceState, confirmed: bool}>> unit id => due or due soon rules
     */
    public function statesForRental(Rental $rental, array $units, ?DateTimeImmutable $today = null): array
    {
        $result = [];
        foreach ($units as $unit) {
            foreach ($this->service->statesForUnit($unit, $today) as $state) {
                if (!$state->status()->needsAttention()) {
                    continue;
                }
                $confirmed = $state->needsConfirmation() && $this->units->isConfirmed($rental->id, $unit->id, $state->template->id);
                $result[$unit->id][] = ['state' => $state, 'confirmed' => $confirmed];
            }
        }

        return $result;
    }

    /** @throws ValidationException if a due maintenance blocks the unit or has to be confirmed first */
    public function assertIssuable(Rental $rental, InventoryNumber $unit, ?DateTimeImmutable $today = null): void
    {
        $blocked = [];
        $open = [];
        foreach ($this->statesForRental($rental, [$unit], $today)[$unit->id] ?? [] as $entry) {
            if ($entry['state']->blocksIssue()) {
                $blocked[] = $entry['state'];
            } elseif ($entry['state']->needsConfirmation() && !$entry['confirmed']) {
                $open[] = $entry['state'];
            }
        }
        if ($blocked !== []) {
            throw new ValidationException([
                'inventoryNumberId' => sprintf('%s ist gesperrt, die Routine-Wartung ist fällig: %s. Erst nach Abschluss der Wartung kann das Exemplar wieder ausgegeben werden.', $unit->number, self::describe($blocked)),
            ]);
        }
        if ($open !== []) {
            throw new ValidationException([
                'inventoryNumberId' => sprintf('%s: Routine-Wartung fällig (%s). Bitte die Ausgabe zuerst bestätigen.', $unit->number, self::describe($open)),
            ]);
        }
    }

    /**
     * Confirms due maintenances (policy "warn") of the given units for the rental.
     *
     * @param InventoryNumber[] $units
     * @return int number of confirmed unit/rule combinations
     */
    public function confirm(Rental $rental, array $units, ?string $userId): int
    {
        $count = 0;
        $now = new DateTimeImmutable();
        foreach ($this->statesForRental($rental, $units) as $unitId => $entries) {
            foreach ($entries as $entry) {
                if ($entry['state']->needsConfirmation() && !$entry['confirmed']) {
                    $this->units->saveConfirmation($rental->id, $unitId, $entry['state']->template->id, $userId, $now);
                    $count++;
                }
            }
        }

        return $count;
    }

    /** @param UnitMaintenanceState[] $states */
    private static function describe(array $states): string
    {
        return implode('; ', array_map(
            static fn (UnitMaintenanceState $s) => $s->template->name . ($s->status() === MaintenanceStatus::InProgress ? ' (in Wartung)' : ''),
            $states,
        ));
    }
}
