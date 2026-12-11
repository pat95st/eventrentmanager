<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Audit\AuditLogger;
use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Exception\NotFoundException;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use DateTimeImmutable;

/** Takes back a retirement; the depreciation then continues as if the unit had never left. */
final class UnretireInventoryNumberHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly ?AuditLogger $audit = null,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof UnretireInventoryNumber);

        $unit = $this->inventoryNumbers->findById($command->inventoryNumberId)
            ?? throw new NotFoundException('Inventarnummer wurde nicht gefunden.');
        if (!$unit->isRetired()) {
            return null;
        }
        $changes = [
            'retired_at' => [$unit->retiredAt?->format('Y-m-d'), null],
            'retirement_type' => [$unit->retirementType?->value, null],
            'retired_reason' => [$unit->retiredReason, null],
        ];
        $unit->retiredAt = null;
        $unit->retiredReason = null;
        $unit->retirementType = null;
        $unit->retiredInventoryCountId = null;
        $unit->updatedAt = new DateTimeImmutable();
        $this->inventoryNumbers->save($unit);

        $this->audit?->record(
            AuditEntityType::INVENTORY_NUMBER,
            $unit->id,
            $unit->number,
            AuditAction::UNRETIRED,
            $changes,
            array_filter(['inventory_count_id' => $command->inventoryCountId]),
        );

        return null;
    }
}
