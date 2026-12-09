<?php

declare(strict_types=1);

namespace App\Application\Damage;

use App\Domain\Damage\Damage;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryNumber\InventoryNumber;
use App\Domain\Rma\RmaRepositoryInterface;

/**
 * Damages and retirement at issue (migration 192): retired units and units
 * blocked by an open damage cannot be issued, for dropdown, scanner and API.
 */
final class DamageIssueGate
{
    public function __construct(
        private readonly DamageRepositoryInterface $damages,
        private readonly RmaRepositoryInterface $rmas,
    ) {
    }

    /** @throws ValidationException */
    public function assertIssuable(InventoryNumber $unit): void
    {
        if ($unit->isRetired()) {
            throw new ValidationException([
                'inventoryNumberId' => 'Diese Inventarnummer wurde am ' . $unit->retiredAt?->format('d.m.Y') . ' ausgemustert und steht nicht mehr für die Vermietung zur Verfügung.',
            ]);
        }

        $blocking = $this->blockingDamages($unit->id);
        if ($blocking !== []) {
            throw new ValidationException([
                'inventoryNumberId' => 'Diese Inventarnummer ist wegen eines offenen Schadens gesperrt („' . $blocking[0]->title . '“). Die Sperre lässt sich am Schaden aufheben.',
            ]);
        }
    }

    /** @return Damage[] open damages that block the unit */
    public function blockingDamages(string $inventoryNumberId): array
    {
        return array_values(array_filter(
            $this->damages->findByInventoryNumber($inventoryNumberId),
            fn (Damage $damage) => $damage->blocksIssue($this->rmaClosed($damage->rmaId)),
        ));
    }

    private function rmaClosed(?string $rmaId): bool
    {
        if ($rmaId === null) {
            return false;
        }
        $rma = $this->rmas->findById($rmaId);

        return $rma === null || $rma->returnedAt !== null;
    }
}
