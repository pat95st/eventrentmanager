<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandInterface;

/** Takes back the retirement of a unit (retired by mistake, unit found again). */
final class UnretireInventoryNumber implements CommandInterface
{
    public function __construct(
        public readonly string $inventoryNumberId,
        // Migration 201: set when reinstated from an inventory count ("wieder aufgetaucht").
        public readonly ?string $inventoryCountId = null,
    ) {
    }
}
