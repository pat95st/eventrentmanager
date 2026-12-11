<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Command;

use App\Application\Command\CommandInterface;
use App\Application\InventoryCount\InventoryCountActor;

/** Closes an open count and freezes its reconciliation. */
final class CloseInventoryCount implements CommandInterface
{
    public function __construct(
        public readonly string $inventoryCountId,
        public readonly InventoryCountActor $actor,
    ) {
    }
}
