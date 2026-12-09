<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandInterface;

final class ReverseDepositTransaction implements CommandInterface
{
    public function __construct(
        public readonly string $transactionId,
        public readonly ?string $note = null,
        public readonly ?string $userId = null,
        public readonly ?string $userName = null,
    ) {
    }
}
