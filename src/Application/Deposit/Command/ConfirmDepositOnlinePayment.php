<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandInterface;
use App\Domain\OnlinePayment\OnlinePaymentProvider;

/**
 * Customer returned from the provider (by payment id) or webhook (by
 * provider reference). Returns the resulting DepositOnlinePayment.
 */
final class ConfirmDepositOnlinePayment implements CommandInterface
{
    private function __construct(
        public readonly ?string $paymentId,
        public readonly ?OnlinePaymentProvider $provider,
        public readonly ?string $providerReference,
    ) {
    }

    public static function byPaymentId(string $paymentId, ?OnlinePaymentProvider $provider = null, ?string $providerReference = null): self
    {
        return new self($paymentId, $provider, $providerReference);
    }

    public static function byProviderReference(OnlinePaymentProvider $provider, string $providerReference): self
    {
        return new self(null, $provider, $providerReference);
    }
}
