<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandInterface;

/** Missing accessories (migration 209): lists the open accessory damages of an event to the customer. */
final class EmailMissingAccessories implements CommandInterface
{
    public function __construct(
        public readonly string $rentalId,
        public readonly string $recipientEmail,
    ) {
    }
}
