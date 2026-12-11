<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Audit\AuditLogger;
use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\InventoryNumber\RetirementType;
use App\Domain\Rental\RentalIssuedItemRepositoryInterface;
use DateTimeImmutable;

final class RetireInventoryNumberHandler implements CommandHandlerInterface
{
    use ParsesDamageInput;

    public function __construct(
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly RentalIssuedItemRepositoryInterface $issuedItems,
        private readonly ?AuditLogger $audit = null,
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
        $rawType = $this->nullIfBlank($command->retirementType);
        $type = $rawType === null ? RetirementType::Sonstiges : RetirementType::tryFrom($rawType);
        if ($type === null) {
            throw new ValidationException(['retirement_type' => 'Bitte eine gültige Abgangsart auswählen.']);
        }
        if ($unit->isRetired()) {
            throw new ValidationException(['retired_at' => 'Das Exemplar ' . $unit->number . ' ist bereits ausgemustert.']);
        }
        if ($this->issuedItems->isInventoryNumberIssued($unit->id)) {
            throw new ValidationException(['retired_at' => 'Das Exemplar ' . $unit->number . ' ist noch ausgegeben. Bitte zuerst die Rückgabe erfassen.']);
        }

        $unit->retiredAt = $date;
        $unit->retiredReason = $this->nullIfBlank($command->reason) !== null ? mb_substr(trim((string) $command->reason), 0, 500) : null;
        $unit->retirementType = $type;
        $unit->retiredInventoryCountId = $this->nullIfBlank($command->inventoryCountId);
        $unit->updatedAt = new DateTimeImmutable();
        $this->inventoryNumbers->save($unit);

        $this->audit?->record(
            AuditEntityType::INVENTORY_NUMBER,
            $unit->id,
            $unit->number,
            AuditAction::RETIRED,
            [
                'retired_at' => [null, $date->format('Y-m-d')],
                'retirement_type' => [null, $type->value],
                'retired_reason' => [null, $unit->retiredReason],
            ],
            array_filter(['inventory_count_id' => $unit->retiredInventoryCountId]),
        );

        return null;
    }
}
