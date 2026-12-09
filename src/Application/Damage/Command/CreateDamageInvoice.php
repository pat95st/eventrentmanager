<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandInterface;

/** Creates a draft damage invoice for the selected damages of one event. */
final class CreateDamageInvoice implements CommandInterface
{
    /** @param string[] $damageIds */
    public function __construct(
        public readonly string $rentalId,
        public readonly array $damageIds,
    ) {
    }
}
