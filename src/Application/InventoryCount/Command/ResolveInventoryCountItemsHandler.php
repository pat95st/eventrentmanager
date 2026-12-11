<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Command;

use App\Application\Audit\AuditLogger;
use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Damage\Command\RetireInventoryNumber;
use App\Application\Damage\Command\RetireInventoryNumberHandler;
use App\Application\Damage\Command\UnretireInventoryNumber;
use App\Application\Damage\Command\UnretireInventoryNumberHandler;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryCount\InventoryCount;
use App\Domain\InventoryCount\InventoryCountItem;
use App\Domain\InventoryCount\InventoryCountItemCategory;
use App\Domain\InventoryCount\InventoryCountRepositoryInterface;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\InventoryNumber\RetirementType;
use DateTimeImmutable;

final class ResolveInventoryCountItemsHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly InventoryCountRepositoryInterface $counts,
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly RetireInventoryNumberHandler $retire,
        private readonly UnretireInventoryNumberHandler $unretire,
        private readonly ?AuditLogger $audit = null,
    ) {
    }

    public function handle(CommandInterface $command): InventoryResolutionResult
    {
        assert($command instanceof ResolveInventoryCountItems);

        $count = $this->counts->findById($command->inventoryCountId)
            ?? throw new NotFoundException('Inventur wurde nicht gefunden.');
        $count->assertClosed();

        $allowed = match ($command->action) {
            ResolveInventoryCountItems::ACTION_WRITE_OFF => [InventoryCountItemCategory::Missing],
            ResolveInventoryCountItems::ACTION_RELOCATE => [InventoryCountItemCategory::WrongLocation, InventoryCountItemCategory::NoWarehouse],
            ResolveInventoryCountItems::ACTION_REINSTATE => [InventoryCountItemCategory::Reappeared],
            default => throw new ValidationException(['action' => 'Unbekannte Aktion.']),
        };
        $selected = array_flip($command->itemIds);
        $items = array_values(array_filter(
            $this->counts->findItems($count->id),
            static fn (InventoryCountItem $item) => isset($selected[$item->id]) && !$item->isResolved() && $item->inventoryNumberId !== null && in_array($item->category, $allowed, true),
        ));
        if ($items === []) {
            throw new ValidationException(['items' => 'Bitte mindestens ein offenes Exemplar auswählen.']);
        }
        if ($command->action === ResolveInventoryCountItems::ACTION_RELOCATE && $count->warehouseId === null) {
            throw new ValidationException(['items' => 'Das Lager dieser Inventur wurde gelöscht; Umbuchen ist nicht mehr möglich.']);
        }
        $writeOffDate = $this->writeOffDate($command, $count);

        $done = 0;
        $errors = [];
        $now = new DateTimeImmutable();
        foreach ($items as $item) {
            try {
                $resolution = match ($command->action) {
                    ResolveInventoryCountItems::ACTION_WRITE_OFF => $this->writeOff($item, $count, $writeOffDate, $command->writeOffReason),
                    ResolveInventoryCountItems::ACTION_RELOCATE => $this->relocate($item, $count),
                    default => $this->reinstate($item, $count),
                };
            } catch (ValidationException $e) {
                $errors[] = $item->code . ': ' . implode(' ', $e->errors());
                continue;
            } catch (NotFoundException) {
                $errors[] = $item->code . ': Exemplar wurde nicht gefunden.';
                continue;
            }
            $item->resolve($resolution, $now, $command->actor->name);
            $this->counts->saveItem($item);
            $done++;
        }

        return new InventoryResolutionResult($done, $errors);
    }

    private function writeOff(InventoryCountItem $item, InventoryCount $count, string $date, ?string $reason): string
    {
        $reason = $reason !== null && trim($reason) !== ''
            ? $reason
            : 'Inventur ' . $count->warehouseName . ' vom ' . $count->startedAt->format('d.m.Y') . ': nicht auffindbar';
        $this->retire->handle(new RetireInventoryNumber((string) $item->inventoryNumberId, $date, $reason, RetirementType::Verloren->value, $count->id));

        return InventoryCountItem::RESOLVED_WRITTEN_OFF;
    }

    private function relocate(InventoryCountItem $item, InventoryCount $count): string
    {
        $unit = $this->inventoryNumbers->findById((string) $item->inventoryNumberId)
            ?? throw new NotFoundException('Inventarnummer wurde nicht gefunden.');
        $before = $unit->warehouseId;
        $unit->warehouseId = $count->warehouseId;
        $unit->updatedAt = new DateTimeImmutable();
        $this->inventoryNumbers->save($unit);

        $this->audit?->record(
            AuditEntityType::INVENTORY_NUMBER,
            $unit->id,
            $unit->number,
            AuditAction::UPDATED,
            ['warehouse' => [$item->expectedWarehouseName, $count->warehouseName]],
            ['inventory_count_id' => $count->id],
        );

        return $before === null ? InventoryCountItem::RESOLVED_ASSIGNED : InventoryCountItem::RESOLVED_RELOCATED;
    }

    private function reinstate(InventoryCountItem $item, InventoryCount $count): string
    {
        $this->unretire->handle(new UnretireInventoryNumber((string) $item->inventoryNumberId, $count->id));

        return InventoryCountItem::RESOLVED_REINSTATED;
    }

    private function writeOffDate(ResolveInventoryCountItems $command, InventoryCount $count): string
    {
        $raw = trim((string) $command->writeOffDate);
        if ($raw === '') {
            return ($count->closedAt ?? new DateTimeImmutable())->format('Y-m-d');
        }
        if (DateTimeImmutable::createFromFormat('!Y-m-d', $raw) === false) {
            throw new ValidationException(['write_off_date' => 'Bitte ein gültiges Abgangsdatum angeben.']);
        }

        return $raw;
    }
}
