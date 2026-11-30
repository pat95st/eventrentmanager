<?php

declare(strict_types=1);

namespace App\Application\Inspection;

use App\Domain\Exception\ValidationException;
use App\Domain\Inspection\InspectionRelease;
use App\Domain\Inspection\InspectionReleaseRepositoryInterface;
use App\Domain\Inspection\InspectionReleaseScope;
use App\Domain\Inspection\RentalInspectionConfirmation;
use App\Domain\Inspection\RentalInspectionConfirmationRepositoryInterface;
use App\Domain\InventoryNumber\InventoryNumber;
use App\Domain\Rental\Rental;
use App\Domain\User\User;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Inspections at issue: which units of a rental have no valid inspection,
 * enforcing blocks and confirmations in IssueRentalItemHandler, collective
 * confirmation of warnings and the release of blocked units by an
 * administrator (always with reason, logged).
 */
final class RentalInspectionGate
{
    /** Error key that carries the inventory number id when a single confirmation is needed. */
    public const UNIT_ERROR_KEY = '_inspectionUnit';

    public function __construct(
        private readonly InspectionStatusService $status,
        private readonly RentalInspectionConfirmationRepositoryInterface $confirmations,
        private readonly InspectionReleaseRepositoryInterface $releases,
        private readonly InspectionAccess $access,
    ) {
    }

    /**
     * @param InventoryNumber[] $units
     * @return array<string, UnitInspectionState[]> unit id => states with an issue (open, confirmed or released)
     */
    public function statesForRental(Rental $rental, array $units, DateTimeImmutable $today = new DateTimeImmutable('today')): array
    {
        $map = [];
        foreach ($units as $unit) {
            $map[$unit->id] = $unit->articleId;
        }
        $result = [];
        foreach ($this->status->statesForUnits($map, $today, ['id' => $rental->id, 'until' => $rental->endDate]) as $unitId => $states) {
            $relevant = array_values(array_filter($states, static fn (UnitInspectionState $s) => $s->gate !== \App\Domain\Inspection\InspectionGate::NONE));
            if ($relevant !== []) {
                $result[$unitId] = $relevant;
            }
        }

        return $result;
    }

    /** @throws ValidationException if the unit is blocked or a warning has to be confirmed first */
    public function assertIssuable(Rental $rental, InventoryNumber $unit, DateTimeImmutable $today = new DateTimeImmutable('today')): void
    {
        $states = $this->statesForRental($rental, [$unit], $today)[$unit->id] ?? [];
        $blocked = array_filter($states, static fn (UnitInspectionState $s) => $s->blocksIssue());
        if ($blocked !== []) {
            throw new ValidationException([
                'inventoryNumberId' => sprintf(
                    '%s ist gesperrt: %s. Nur ein Administrator kann die Sperre aufheben.',
                    $unit->number,
                    self::describe($blocked),
                ),
                self::UNIT_ERROR_KEY => $unit->id,
            ]);
        }
        $open = array_filter($states, static fn (UnitInspectionState $s) => $s->needsConfirmation());
        if ($open !== []) {
            throw new ValidationException([
                'inventoryNumberId' => sprintf('%s: %s. Bitte die Ausgabe zuerst bestätigen.', $unit->number, self::describe($open)),
                self::UNIT_ERROR_KEY => $unit->id,
            ]);
        }
    }

    /**
     * Confirms open warnings of the given units for the rental.
     *
     * @param InventoryNumber[] $units
     * @return int number of confirmed unit/type combinations
     */
    public function confirm(Rental $rental, array $units, ?User $actor): int
    {
        $count = 0;
        $now = new DateTimeImmutable();
        foreach ($this->statesForRental($rental, $units) as $unitId => $states) {
            foreach ($states as $state) {
                if (!$state->needsConfirmation()) {
                    continue;
                }
                $this->confirmations->save(new RentalInspectionConfirmation(
                    id: Uuid::v4(),
                    rentalId: $rental->id,
                    inventoryNumberId: $unitId,
                    inspectionTypeId: $state->type->id,
                    issue: $state->issue?->value ?? 'missing',
                    confirmedByUserId: $actor?->id,
                    confirmedAt: $now,
                ));
                $count++;
            }
        }

        return $count;
    }

    /**
     * Releases blocked units (administrators only).
     *
     * @param InventoryNumber[] $units
     * @return int number of released unit/type combinations
     * @throws ValidationException
     */
    public function release(Rental $rental, array $units, ?User $actor, string $scope, ?string $validUntil, ?string $reason): int
    {
        if (!$this->access->canRelease($actor)) {
            throw new ValidationException(['release' => 'Nur Administratoren dürfen gesperrte Geräte freigeben.']);
        }
        $errors = [];
        $scopeEnum = InspectionReleaseScope::tryFrom($scope);
        if ($scopeEnum === null) {
            $errors['scope'] = 'Bitte wählen, wie lange die Freigabe gelten soll.';
        }
        $reason = trim((string) $reason);
        if ($reason === '') {
            $errors['reason'] = 'Bitte eine Begründung für die Freigabe angeben.';
        }
        $until = null;
        if ($scopeEnum === InspectionReleaseScope::UntilDate) {
            $until = DateTimeImmutable::createFromFormat('!Y-m-d', trim((string) $validUntil)) ?: null;
            if ($until === null || $until < new DateTimeImmutable('today')) {
                $errors['validUntil'] = 'Bitte ein Datum ab heute angeben, bis zu dem die Freigabe gilt.';
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $count = 0;
        $now = new DateTimeImmutable();
        foreach ($this->statesForRental($rental, $units) as $unitId => $states) {
            foreach ($states as $state) {
                if ($state->gate === \App\Domain\Inspection\InspectionGate::NONE || $state->activeRelease !== null) {
                    continue;
                }
                if (!$state->blocksIssue() && !$state->needsConfirmation()) {
                    continue;
                }
                $this->releases->save(new InspectionRelease(
                    id: Uuid::v4(),
                    inventoryNumberId: $unitId,
                    inspectionTypeId: $state->type->id,
                    scope: $scopeEnum,
                    rentalId: $scopeEnum === InspectionReleaseScope::Rental ? $rental->id : null,
                    validUntil: $until,
                    reason: mb_substr($reason, 0, 2000),
                    releasedByUserId: $actor?->id,
                    releasedAt: $now,
                ));
                $count++;
            }
        }

        return $count;
    }

    /**
     * Releases one blocked unit outside of a rental (inventory number page),
     * until a date or until the next inspection (administrators only).
     *
     * @throws ValidationException
     */
    public function releaseUnit(InventoryNumber $unit, string $inspectionTypeId, ?User $actor, string $scope, ?string $validUntil, ?string $reason): void
    {
        if (!$this->access->canRelease($actor)) {
            throw new ValidationException(['release' => 'Nur Administratoren dürfen gesperrte Geräte freigeben.']);
        }
        $scopeEnum = InspectionReleaseScope::tryFrom($scope);
        $errors = [];
        if ($scopeEnum === null || $scopeEnum === InspectionReleaseScope::Rental) {
            $errors['scope'] = 'Außerhalb einer Vermietung kann nur bis zu einem Datum oder bis zur nächsten Prüfung freigegeben werden.';
        }
        $reason = trim((string) $reason);
        if ($reason === '') {
            $errors['reason'] = 'Bitte eine Begründung für die Freigabe angeben.';
        }
        $until = null;
        if ($scopeEnum === InspectionReleaseScope::UntilDate) {
            $until = DateTimeImmutable::createFromFormat('!Y-m-d', trim((string) $validUntil)) ?: null;
            if ($until === null || $until < new DateTimeImmutable('today')) {
                $errors['validUntil'] = 'Bitte ein Datum ab heute angeben, bis zu dem die Freigabe gilt.';
            }
        }
        $state = null;
        foreach ($this->status->statesForUnits([$unit->id => $unit->articleId], new DateTimeImmutable('today'))[$unit->id] ?? [] as $candidate) {
            if ($candidate->type->id === $inspectionTypeId) {
                $state = $candidate;
            }
        }
        if ($state === null || $state->gate === \App\Domain\Inspection\InspectionGate::NONE) {
            $errors['release'] = 'Für diese Prüfung liegt keine Sperre oder Warnung vor.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $this->releases->save(new InspectionRelease(
            id: Uuid::v4(),
            inventoryNumberId: $unit->id,
            inspectionTypeId: $inspectionTypeId,
            scope: $scopeEnum,
            rentalId: null,
            validUntil: $until,
            reason: mb_substr($reason, 0, 2000),
            releasedByUserId: $actor?->id,
            releasedAt: new DateTimeImmutable(),
        ));
    }

    /** @param UnitInspectionState[] $states */
    private static function describe(array $states): string
    {
        return implode('; ', array_map(static fn (UnitInspectionState $s) => $s->type->name . ' ' . ($s->issue?->label() ?? ''), $states));
    }
}
