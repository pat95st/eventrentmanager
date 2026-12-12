<?php

declare(strict_types=1);

namespace App\Application\Rental\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Damage\Damage;
use App\Domain\Damage\DamageLiability;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Damage\DamageSettingsRepositoryInterface;
use App\Domain\Damage\DamageStatus;
use App\Domain\Exception\NotFoundException;
use App\Domain\Rental\RentalIssuedItemRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Rma\Rma;
use App\Domain\Rma\RmaKind;
use App\Domain\Rma\RmaRepositoryInterface;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Markiert einen Ausgabe-Eintrag als zurückgegeben. War der Funktionstest
 * nicht erfolgreich, wird ein Schaden (migration 192) für die betroffene
 * Inventarnummer gemeldet — direkt über die Repositories, nicht über den
 * CommandBus (Handler-Konvention: Handler rufen Repositories auf, nie andere
 * Handler). On request an RMA is created and linked to the damage.
 *
 * Missing accessories (migration 209) are recorded independently of the
 * function test: every accessory line with missing pieces becomes a damage
 * with the replacement value, optionally provisional (see AccessoryDamages).
 *
 * @return string|null id of the reported damage, null if the test passed
 */
final class ReturnRentalItemHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly RentalIssuedItemRepositoryInterface $issuedItems,
        private readonly RentalRepositoryInterface $rentals,
        private readonly RmaRepositoryInterface $rmas,
        private readonly ?DamageRepositoryInterface $damages = null,
        private readonly ?DamageSettingsRepositoryInterface $damageSettings = null,
        // Routine maintenance (migration 208): counter readings, rentals counter, due rules.
        private readonly ?\App\Application\RoutineMaintenance\RoutineMaintenanceService $routineMaintenance = null,
        private readonly ?\App\Application\Damage\AccessoryDamages $accessoryDamages = null,
    ) {
    }

    public function handle(CommandInterface $command): ?string
    {
        assert($command instanceof ReturnRentalItem);

        $issuedItem = $this->issuedItems->findById($command->issuedItemId);
        if ($issuedItem === null) {
            throw new NotFoundException("Ausgabe-Eintrag \"{$command->issuedItemId}\" wurde nicht gefunden.");
        }

        // Validated before anything is saved: required counters, plausibility.
        $readings = $this->routineMaintenance?->prepareReturn($issuedItem, $command->counterReadings, $command->confirmImplausibleReadings) ?? [];
        $accessoryLines = $this->accessoryDamages?->prepare($issuedItem, $command->accessoryReturns) ?? [];

        $now = new DateTimeImmutable();
        $issuedItem->returnedAt = $now;
        $issuedItem->functionTestPassed = $command->functionTestPassed;

        $this->issuedItems->save($issuedItem);
        $this->routineMaintenance?->completeReturn($issuedItem, $readings, $command->reportedByUserId, $command->reportedByName);

        $rental = null;
        $eventName = 'unbekannte Vermietung';
        if ($accessoryLines !== [] || !$command->functionTestPassed) {
            $rental = $this->rentals->findById($issuedItem->rentalId);
            $eventName = $rental?->eventName ?? $eventName;
        }

        if ($accessoryLines !== [] && $this->accessoryDamages !== null) {
            $this->accessoryDamages->report(
                $issuedItem,
                $accessoryLines,
                $rental?->customerId,
                $eventName,
                $command->accessoryProvisional,
                $command->accessoryBlockUnit,
                $command->accessoryRmaKind,
                $command->reportedByUserId,
                $command->reportedByName,
                $now,
            );
        }

        if ($command->functionTestPassed) {
            return null;
        }
        $description = $command->damageDescription !== null && trim($command->damageDescription) !== '' ? trim($command->damageDescription) : null;

        $rmaId = null;
        if ($command->rmaKind !== null || $this->damages === null) {
            // Without the damage module (old wiring) the RMA is always created, as before.
            $rma = new Rma(
                id: Uuid::v4(),
                inventoryNumberId: $issuedItem->inventoryNumberId,
                kind: RmaKind::tryFrom((string) $command->rmaKind) ?? RmaKind::Extern,
                reason: "Funktionstest bei Rückgabe aus Vermietung \"{$eventName}\" nicht erfolgreich.",
                serviceProvider: null,
                rmaReference: null,
                sentAt: null,
                returnedAt: null,
                notes: $description,
                workedHours: null,
                createdAt: $now,
                updatedAt: $now,
            );
            $this->rmas->save($rma);
            $rmaId = $rma->id;
        }

        if ($this->damages === null) {
            return null;
        }

        $damage = new Damage(
            id: Uuid::v4(),
            rentalId: $issuedItem->rentalId,
            customerId: $rental?->customerId,
            articleId: $issuedItem->articleId,
            inventoryNumberId: $issuedItem->inventoryNumberId,
            issuedItemId: $issuedItem->id,
            title: 'Funktionstest bei Rückgabe nicht bestanden',
            description: $description,
            status: DamageStatus::Gemeldet,
            liability: DamageLiability::Kunde,
            isTotalLoss: false,
            estimatedAmount: null,
            finalAmount: null,
            blocksUnit: $command->blockUnit ?? ($this->damageSettings?->get()->blockUnitDefault ?? true),
            rmaId: $rmaId,
            invoiceId: null,
            reportedByUserId: $command->reportedByUserId,
            reportedByName: $command->reportedByName,
            reportedAt: $now,
            discardReason: null,
            createdAt: $now,
            updatedAt: $now,
        );
        $this->damages->save($damage);

        return $damage->id;
    }
}
