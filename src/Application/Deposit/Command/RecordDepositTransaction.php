<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandInterface;

/** Manual booking: deposit collected or refunded (cash, transfer, card terminal). */
final class RecordDepositTransaction implements CommandInterface
{
    public function __construct(
        public readonly string $rentalId,
        public readonly string $type, // collected | refunded
        public readonly ?string $amount,
        public readonly string $method,
        public readonly ?string $bookedOn = null, // Y-m-d, default today
        public readonly ?string $reference = null,
        public readonly ?string $note = null,
        public readonly ?string $userId = null,
        public readonly ?string $userName = null,
    ) {
    }
}
