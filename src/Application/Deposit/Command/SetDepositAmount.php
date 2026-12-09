<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandInterface;

/** Manual deposit amount of an event; an empty amount returns to the calculated one. */
final class SetDepositAmount implements CommandInterface
{
    public function __construct(
        public readonly string $rentalId,
        public readonly ?string $amount,
        public readonly ?string $reason = null,
    ) {
    }
}
