<?php

declare(strict_types=1);

namespace App\Domain\InventoryCount;

use DateTimeImmutable;

/**
 * One scan in an inventory count. Unknown codes are kept with
 * inventoryNumberId = null. clientScanId makes resubmitting the offline
 * queue idempotent.
 */
final class InventoryCountScan
{
    public function __construct(
        public readonly string $id,
        public readonly string $inventoryCountId,
        public readonly string $code,
        public readonly ?string $inventoryNumberId,
        public readonly ?string $clientScanId,
        public readonly DateTimeImmutable $scannedAt,
        public readonly DateTimeImmutable $receivedAt,
        public readonly ?string $userId,
        public readonly ?string $userName,
    ) {
    }
}
