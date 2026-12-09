<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandInterface;
use App\Domain\OnlinePayment\OnlinePaymentProvider;

/** Public payment page: opens a checkout for the outstanding deposit; returns the redirect URL. */
final class StartDepositOnlinePayment implements CommandInterface
{
    public function __construct(
        public readonly string $token,
        public readonly OnlinePaymentProvider $provider,
        public readonly ?string $fallbackBaseUrl = null,
    ) {
    }
}
