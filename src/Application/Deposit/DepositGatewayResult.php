<?php

declare(strict_types=1);

namespace App\Application\Deposit;

use App\Domain\Deposit\DepositOnlinePaymentStatus;
use DateTimeImmutable;

final class DepositGatewayResult
{
    public function __construct(
        // Authorized (PayPal), Completed (SumUp), Pending, Failed or Cancelled
        public readonly DepositOnlinePaymentStatus $status,
        public readonly ?string $amount = null,
        public readonly ?string $currency = null,
        // PayPal authorization id / SumUp transaction id
        public readonly ?string $transactionId = null,
        public readonly ?DateTimeImmutable $expiresAt = null,
        public readonly ?string $message = null,
    ) {
    }
}
