<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandInterface;

/** Creates an RMA (external repair or own repair) for the unit of a damage and links it. */
final class CreateRmaForDamage implements CommandInterface
{
    public function __construct(
        public readonly string $damageId,
        public readonly string $kind,
    ) {
    }
}
