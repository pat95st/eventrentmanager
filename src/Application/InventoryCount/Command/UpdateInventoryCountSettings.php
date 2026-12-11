<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Command;

use App\Application\Command\CommandInterface;

/** Global default for "not seen for X months". */
final class UpdateInventoryCountSettings implements CommandInterface
{
    public function __construct(public readonly ?string $defaultNotSeenMonths)
    {
    }
}
