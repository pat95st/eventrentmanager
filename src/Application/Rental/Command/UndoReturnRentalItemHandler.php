<?php

declare(strict_types=1);

namespace App\Application\Rental\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Rental\RentalIssuedItemRepositoryInterface;

/**
 * Macht eine Rückgabe rückgängig (z. B. Fehlbedienung). Ein dabei automatisch
 * angelegter RMA-Vorgang wird bewusst NICHT gelöscht, da er unabhängig von der
 * Rückgabe-Erfassung Bestand haben soll (siehe Dokumentation).
 * Exception: damages for missing accessories (migration 209) that were not
 * processed further are removed together with their still open RMA.
 */
final class UndoReturnRentalItemHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly RentalIssuedItemRepositoryInterface $issuedItems,
        // Routine maintenance (migration 208): the rental no longer counts, its counter readings are removed.
        private readonly ?\App\Application\RoutineMaintenance\RoutineMaintenanceService $routineMaintenance = null,
        // Missing accessories (migration 209): unprocessed accessory damages of the return are removed.
        private readonly ?\App\Application\Damage\AccessoryDamages $accessoryDamages = null,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof UndoReturnRentalItem);

        $issuedItem = $this->issuedItems->findById($command->issuedItemId);
        if ($issuedItem === null) {
            throw new NotFoundException("Ausgabe-Eintrag \"{$command->issuedItemId}\" wurde nicht gefunden.");
        }

        $issuedItem->returnedAt = null;
        $issuedItem->functionTestPassed = null;

        $this->issuedItems->save($issuedItem);
        $this->routineMaintenance?->undoReturn($issuedItem->id);
        $this->accessoryDamages?->removeForUndoneReturn($issuedItem->id);

        return null;
    }
}
