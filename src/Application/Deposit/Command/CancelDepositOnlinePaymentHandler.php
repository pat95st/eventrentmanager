<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Deposit\DepositOnlinePaymentRepositoryInterface;
use App\Domain\Deposit\DepositOnlinePaymentStatus;
use App\Domain\Deposit\DepositRepositoryInterface;
use DateTimeImmutable;

/** The customer cancelled at the provider: mark a pending payment cancelled. */
final class CancelDepositOnlinePaymentHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly DepositRepositoryInterface $deposits,
        private readonly DepositOnlinePaymentRepositoryInterface $payments,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof CancelDepositOnlinePayment);

        $deposit = $this->deposits->findByPaymentToken($command->token);
        $payment = $this->payments->findById($command->paymentId);
        if ($deposit === null || $payment === null || $payment->depositId !== $deposit->id) {
            return null;
        }
        if ($payment->status === DepositOnlinePaymentStatus::Pending) {
            $payment->status = DepositOnlinePaymentStatus::Cancelled;
            $payment->failureReason = 'Vom Kunden abgebrochen.';
            $payment->updatedAt = new DateTimeImmutable();
            $this->payments->save($payment);
        }

        return null;
    }
}
