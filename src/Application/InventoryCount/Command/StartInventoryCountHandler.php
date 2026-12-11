<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Command;

use App\Application\Audit\AuditLogger;
use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryCount\InventoryCount;
use App\Domain\InventoryCount\InventoryCountRepositoryInterface;
use App\Domain\InventoryCount\InventoryCountStatus;
use App\Domain\Warehouse\WarehouseRepositoryInterface;
use App\Shared\Uuid;
use DateTimeImmutable;

final class StartInventoryCountHandler implements CommandHandlerInterface
{
    use ParsesNotSeenMonths;

    public function __construct(
        private readonly InventoryCountRepositoryInterface $counts,
        private readonly WarehouseRepositoryInterface $warehouses,
        private readonly ?AuditLogger $audit = null,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof StartInventoryCount);

        $warehouse = $this->warehouses->findById($command->warehouseId);
        if ($warehouse === null) {
            throw new ValidationException(['warehouse_id' => 'Bitte ein Lager auswählen.']);
        }
        if ($this->counts->findOpenByWarehouse($warehouse->id) !== null) {
            throw new ValidationException(['warehouse_id' => 'Für dieses Lager läuft bereits eine Inventur. Bitte diese zuerst abschließen oder abbrechen.']);
        }
        $months = $this->parseNotSeenMonths($command->notSeenMonths) ?? $this->counts->defaultNotSeenMonths();
        $note = $command->note !== null && trim($command->note) !== '' ? mb_substr(trim($command->note), 0, 500) : null;

        $count = new InventoryCount(
            id: Uuid::v4(),
            warehouseId: $warehouse->id,
            warehouseName: $warehouse->name,
            status: InventoryCountStatus::Offen,
            notSeenMonths: $months,
            note: $note,
            startedAt: new DateTimeImmutable(),
            startedByUserId: $command->actor->userId,
            startedByName: $command->actor->name,
        );
        $this->counts->save($count);

        $this->audit?->record(AuditEntityType::INVENTORY_COUNT, $count->id, $this->label($count), AuditAction::CREATED, [
            'warehouse' => [null, $warehouse->name],
            'not_seen_months' => [null, $months],
        ]);

        return $count->id;
    }

    private function label(InventoryCount $count): string
    {
        return 'Inventur ' . $count->warehouseName . ' vom ' . $count->startedAt->format('d.m.Y');
    }
}
