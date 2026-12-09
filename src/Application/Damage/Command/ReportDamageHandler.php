<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Damage\TotalLossValue;
use App\Domain\Damage\Damage;
use App\Domain\Damage\DamageLiability;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Damage\DamageSettingsRepositoryInterface;
use App\Domain\Damage\DamageStatus;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Rental\RentalIssuedItemRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Shared\Uuid;
use DateTimeImmutable;

final class ReportDamageHandler implements CommandHandlerInterface
{
    use ParsesDamageInput;

    public function __construct(
        private readonly DamageRepositoryInterface $damages,
        private readonly DamageSettingsRepositoryInterface $settings,
        private readonly RentalRepositoryInterface $rentals,
        private readonly RentalIssuedItemRepositoryInterface $issuedItems,
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly TotalLossValue $totalLossValue,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof ReportDamage);

        $rentalId = $this->nullIfBlank($command->rentalId);
        $inventoryNumberId = $this->nullIfBlank($command->inventoryNumberId);
        $issuedItemId = $this->nullIfBlank($command->issuedItemId);

        if ($issuedItemId !== null) {
            $issuedItem = $this->issuedItems->findById($issuedItemId)
                ?? throw new NotFoundException("Ausgabe-Eintrag \"{$issuedItemId}\" wurde nicht gefunden.");
            $rentalId = $issuedItem->rentalId;
            $inventoryNumberId = $issuedItem->inventoryNumberId;
        }

        $customerId = null;
        if ($rentalId !== null) {
            $rental = $this->rentals->findById($rentalId)
                ?? throw new NotFoundException("Veranstaltung \"{$rentalId}\" wurde nicht gefunden.");
            $customerId = $rental->customerId;
        }

        $articleId = null;
        if ($inventoryNumberId !== null) {
            $unit = $this->inventoryNumbers->findById($inventoryNumberId)
                ?? throw new NotFoundException("Inventarnummer \"{$inventoryNumberId}\" wurde nicht gefunden.");
            $articleId = $unit->articleId;
        }

        $errors = [];
        if ($rentalId === null && $inventoryNumberId === null) {
            $errors['inventory_number'] = 'Ein interner Schaden braucht eine Inventarnummer.';
        }

        $title = trim($command->title);
        if ($title === '') {
            $errors['title'] = 'Bitte kurz beschreiben, was beschädigt ist.';
        } elseif (mb_strlen($title) > 255) {
            $errors['title'] = 'Die Kurzbeschreibung darf höchstens 255 Zeichen lang sein.';
        }

        $liability = DamageLiability::tryFrom((string) $command->liability)
            ?? ($rentalId !== null ? DamageLiability::Kunde : DamageLiability::Intern);
        if ($rentalId === null && $liability !== DamageLiability::Intern) {
            $errors['liability'] = 'Ein Schaden ohne Veranstaltung kann keinem Kunden zugeordnet werden.';
        }

        $estimated = $this->parseAmount($command->estimatedAmount, 'estimated_amount', $errors);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        if ($command->isTotalLoss && $estimated === null && $inventoryNumberId !== null) {
            $estimated = $this->totalLossValue->forInventoryNumber($inventoryNumberId);
        }

        $blocksUnit = $inventoryNumberId !== null
            && ($command->blocksUnit ?? $this->settings->get()->blockUnitDefault);

        $now = new DateTimeImmutable();
        $damage = new Damage(
            id: Uuid::v4(),
            rentalId: $rentalId,
            customerId: $customerId,
            articleId: $articleId,
            inventoryNumberId: $inventoryNumberId,
            issuedItemId: $issuedItemId,
            title: $title,
            description: $this->nullIfBlank($command->description),
            status: DamageStatus::Gemeldet,
            liability: $liability,
            isTotalLoss: $command->isTotalLoss,
            estimatedAmount: $estimated,
            finalAmount: null,
            blocksUnit: $blocksUnit,
            rmaId: null,
            invoiceId: null,
            reportedByUserId: $this->nullIfBlank($command->reportedByUserId),
            reportedByName: $this->nullIfBlank($command->reportedByName),
            reportedAt: $now,
            discardReason: null,
            createdAt: $now,
            updatedAt: $now,
        );
        $this->damages->save($damage);

        return $damage->id;
    }
}
