<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandInterface;

/** Edits a damage: description, liability, total loss, amounts and the block of the unit. */
final class UpdateDamage implements CommandInterface
{
    public function __construct(
        public readonly string $damageId,
        public readonly string $title,
        public readonly ?string $description,
        public readonly string $liability,
        public readonly bool $isTotalLoss,
        public readonly ?string $estimatedAmount,
        public readonly ?string $finalAmount,
        public readonly bool $blocksUnit,
    ) {
    }
}
