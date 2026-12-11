<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Command;

use App\Application\Audit\AuditLogger;
use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\InventoryCount\InventoryCountReconciler;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Exception\NotFoundException;
use App\Domain\InventoryCount\InventoryCountItem;
use App\Domain\InventoryCount\InventoryCountRepositoryInterface;
use DateTimeImmutable;

/** Handles CloseInventoryCount and CancelInventoryCount. */
final class FinishInventoryCountHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly InventoryCountRepositoryInterface $counts,
        private readonly InventoryCountReconciler $reconciler,
        private readonly ?AuditLogger $audit = null,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof CloseInventoryCount || $command instanceof CancelInventoryCount);

        $count = $this->counts->findById($command->inventoryCountId)
            ?? throw new NotFoundException('Inventur wurde nicht gefunden.');
        $now = new DateTimeImmutable();
        $before = $count->status->value;
        $context = [];

        if ($command instanceof CloseInventoryCount) {
            $count->assertOpen();
            $items = $this->reconciler->reconcile($count);
            $count->close($now, $command->actor->userId, $command->actor->name);
            $this->counts->replaceItems($count->id, $items);
            $context = $this->summary($items);
            $action = AuditAction::CLOSED;
        } else {
            $count->cancel($now, $command->actor->userId, $command->actor->name);
            $action = AuditAction::ABORTED;
        }
        $this->counts->save($count);

        $this->audit?->record(
            AuditEntityType::INVENTORY_COUNT,
            $count->id,
            'Inventur ' . $count->warehouseName . ' vom ' . $count->startedAt->format('d.m.Y'),
            $action,
            ['status' => [$before, $count->status->value]],
            $context,
        );

        return null;
    }

    /**
     * @param InventoryCountItem[] $items
     * @return array<string, int> category => number of rows
     */
    private function summary(array $items): array
    {
        $summary = [];
        foreach ($items as $item) {
            $summary[$item->category->value] = ($summary[$item->category->value] ?? 0) + 1;
        }

        return $summary;
    }
}
