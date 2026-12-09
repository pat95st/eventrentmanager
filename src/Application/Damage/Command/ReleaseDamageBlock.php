<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandInterface;

/** Lifts the block of the unit (e.g. repaired without an RMA). */
final class ReleaseDamageBlock implements CommandInterface
{
    public function __construct(public readonly string $damageId)
    {
    }
}
