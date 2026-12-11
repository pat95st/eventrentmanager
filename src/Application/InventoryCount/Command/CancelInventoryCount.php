<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Command;

use App\Application\Command\CommandInterface;
use App\Application\InventoryCount\InventoryCountActor;

/** Cancels an open count; its scans are kept, no reconciliation is stored. */
final class CancelInventoryCount implements CommandInterface
{
    public function __construct(
        public readonly string $inventoryCountId,
        public readonly InventoryCountActor $actor,
    ) {
    }
}
