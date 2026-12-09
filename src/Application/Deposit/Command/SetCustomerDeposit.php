<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandInterface;

final class SetCustomerDeposit implements CommandInterface
{
    public function __construct(
        public readonly string $customerId,
        public readonly string $mode, // default | none | fixed
        public readonly ?string $amount,
    ) {
    }
}
