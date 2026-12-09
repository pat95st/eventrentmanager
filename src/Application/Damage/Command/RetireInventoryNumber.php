<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandInterface;

/** Retires a unit ("ausmustern"), e.g. after a loss or total loss. */
final class RetireInventoryNumber implements CommandInterface
{
    public function __construct(
        public readonly string $inventoryNumberId,
        public readonly ?string $retiredAt,
        public readonly ?string $reason,
    ) {
    }
}
