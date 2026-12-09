<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandInterface;

/** Refunds (part of) a deposit charged online (SumUp) through the provider API. */
final class RefundDepositOnlinePayment implements CommandInterface
{
    public function __construct(
        public readonly string $onlinePaymentId,
        public readonly ?string $amount,
        public readonly ?string $userId = null,
        public readonly ?string $userName = null,
    ) {
    }
}
