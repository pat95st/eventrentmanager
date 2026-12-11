<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Command;

use App\Application\Command\CommandInterface;
use App\Application\InventoryCount\InventoryCountActor;

/**
 * Records one or more scans of an open count (the PWA sends its offline
 * queue in one batch). Returns one InventoryScanResult per scan.
 */
final class RecordInventoryScans implements CommandInterface
{
    /**
     * @param list<array{code: string, client_id?: string|null, scanned_at?: string|null}> $scans
     */
    public function __construct(
        public readonly string $inventoryCountId,
        public readonly array $scans,
        public readonly InventoryCountActor $actor,
    ) {
    }
}
