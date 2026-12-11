<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Command;

use App\Application\Command\CommandInterface;
use App\Application\InventoryCount\InventoryCountActor;

/** Starts an inventory count for a warehouse; returns the id of the new count. */
final class StartInventoryCount implements CommandInterface
{
    public function __construct(
        public readonly string $warehouseId,
        public readonly ?string $notSeenMonths, // null/blank = global default
        public readonly ?string $note,
        public readonly InventoryCountActor $actor,
    ) {
    }
}
