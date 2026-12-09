<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandInterface;

final class CancelDepositOnlinePayment implements CommandInterface
{
    public function __construct(public readonly string $token, public readonly string $paymentId)
    {
    }
}
