<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Command;

use App\Application\Command\CommandInterface;
use App\Application\InventoryCount\InventoryCountActor;

/**
 * Acts on rows of a closed count:
 *  - ACTION_WRITE_OFF: retire missing units as "verloren" (disposal in the AfA)
 *  - ACTION_RELOCATE:  set the home warehouse of wrong-location / unassigned units to the counted warehouse
 *  - ACTION_REINSTATE: take back the retirement of reappeared units
 *
 * Returns an InventoryResolutionResult.
 */
final class ResolveInventoryCountItems implements CommandInterface
{
    public const ACTION_WRITE_OFF = 'write_off';
    public const ACTION_RELOCATE = 'relocate';
    public const ACTION_REINSTATE = 'reinstate';

    /** @param string[] $itemIds */
    public function __construct(
        public readonly string $inventoryCountId,
        public readonly string $action,
        public readonly array $itemIds,
        public readonly InventoryCountActor $actor,
        public readonly ?string $writeOffDate = null, // Y-m-d, default: closing date of the count
        public readonly ?string $writeOffReason = null,
    ) {
    }
}
