<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Deposit\DepositPaymentGatewayRegistry;
use App\Application\OnlinePayment\PaymentGatewayException;
use App\Domain\Deposit\DepositLedger;
use App\Domain\Deposit\DepositOnlinePaymentRepositoryInterface;
use App\Domain\Deposit\DepositOnlinePaymentStatus;
use App\Domain\Deposit\DepositTransactionRepositoryInterface;
use App\Domain\Deposit\DepositTransactionType;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\OnlinePayment\OnlinePaymentSettingsRepositoryInterface;
use DateTimeImmutable;

/**
 * Voids the authorization at PayPal. An expired authorization is no longer
 * held by PayPal; it is only booked as released. Returns the deposit id.
 */
final class ReleaseDepositAuthorizationHandler implements CommandHandlerInterface
{
    use BooksDepositTransactions;

    public function __construct(
        private readonly DepositOnlinePaymentRepositoryInterface $payments,
        private readonly DepositTransactionRepositoryInterface $transactions,
        private readonly OnlinePaymentSettingsRepositoryInterface $settings,
        private readonly DepositPaymentGatewayRegistry $gateways,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof ReleaseDepositAuthorization);

        $payment = $this->payments->findById($command->onlinePaymentId)
            ?? throw new NotFoundException('Online-Kaution wurde nicht gefunden.');
        if (!$payment->isAuthorization() || $payment->status !== DepositOnlinePaymentStatus::Authorized) {
            throw new ValidationException(['online_payment_id' => 'Nur eine aktive PayPal-Vorautorisierung kann freigegeben werden.']);
        }
        $now = new DateTimeImmutable();
        $expired = $payment->isExpired($now);
        if (!$expired) {
            try {
                $this->gateways->get($payment->provider)->releaseDeposit($this->settings->get(), (string) $payment->transactionId);
            } catch (PaymentGatewayException $e) {
                error_log('[Materialverleih] Deposit release failed: ' . $e->getMessage());
                throw new ValidationException(['online_payment_id' => 'PayPal hat die Freigabe abgelehnt: ' . $e->getMessage()]);
            }
        }

        $remaining = (new DepositLedger($this->transactions->findByDeposit($payment->depositId)))->remainingOf($payment);
        if ($remaining > 0) {
            $this->transactions->add($this->entry(
                $payment->depositId,
                DepositTransactionType::Released,
                $remaining,
                $payment->method(),
                null,
                $payment->id,
                $payment->transactionId,
                $expired ? 'Vorautorisierung abgelaufen' : 'Vorautorisierung freigegeben',
                $command->userId,
                $command->userName,
            ));
        }
        $payment->status = DepositOnlinePaymentStatus::Closed;
        $payment->updatedAt = $now;
        $this->payments->save($payment);

        return $payment->depositId;
    }
}
