<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandInterface;

/** Releases (the rest of) a PayPal pre-authorization. */
final class ReleaseDepositAuthorization implements CommandInterface
{
    public function __construct(
        public readonly string $onlinePaymentId,
        public readonly ?string $userId = null,
        public readonly ?string $userName = null,
    ) {
    }
}
