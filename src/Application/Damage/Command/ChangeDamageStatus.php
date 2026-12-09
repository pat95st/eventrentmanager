<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandInterface;

/** Moves a damage to another status (see ChangeDamageStatusHandler for the allowed steps). */
final class ChangeDamageStatus implements CommandInterface
{
    public function __construct(
        public readonly string $damageId,
        public readonly string $status,
        // required when discarding
        public readonly ?string $reason = null,
    ) {
    }
}
