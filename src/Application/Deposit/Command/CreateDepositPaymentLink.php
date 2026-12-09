<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandInterface;

/** Returns the (existing or new) public payment token of the event's deposit. */
final class CreateDepositPaymentLink implements CommandInterface
{
    public function __construct(public readonly string $rentalId, public readonly bool $renew = false)
    {
    }
}
