<?php

declare(strict_types=1);

namespace App\Application\Deposit;

final class DepositCheckoutRequest
{
    public function __construct(
        // our DepositOnlinePayment id — unique reference at the provider
        public readonly string $paymentId,
        public readonly string $depositId,
        public readonly string $amount, // "123.45"
        public readonly string $currency,
        public readonly string $description,
        public readonly string $returnUrl,
        public readonly string $cancelUrl,
        public readonly string $webhookUrl,
    ) {
    }
}
