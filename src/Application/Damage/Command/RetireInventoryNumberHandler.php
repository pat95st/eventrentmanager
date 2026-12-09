<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Rental\RentalIssuedItemRepositoryInterface;
use DateTimeImmutable;

final class RetireInventoryNumberHandler implements CommandHandlerInterface
{
    use ParsesDamageInput;

    public function __construct(
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly RentalIssuedItemRepositoryInterface $issuedItems,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof RetireInventoryNumber);

        $unit = $this->inventoryNumbers->findById($command->inventoryNumberId)
            ?? throw new NotFoundException('Inventarnummer wurde nicht gefunden.');

        $date = new DateTimeImmutable('today');
        $raw = $this->nullIfBlank($command->retiredAt);
        if ($raw !== null) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
            if ($parsed === false) {
                throw new ValidationException(['retired_at' => 'Bitte ein gültiges Datum angeben.']);
            }
            $date = $parsed;
        }
        if ($this->issuedItems->isInventoryNumberIssued($unit->id)) {
            throw new ValidationException(['retired_at' => 'Das Exemplar ist noch ausgegeben. Bitte zuerst die Rückgabe erfassen.']);
        }

        $unit->retiredAt = $date;
        $unit->retiredReason = $this->nullIfBlank($command->reason) !== null ? mb_substr(trim((string) $command->reason), 0, 500) : null;
        $unit->updatedAt = new DateTimeImmutable();
        $this->inventoryNumbers->save($unit);

        return null;
    }
}
