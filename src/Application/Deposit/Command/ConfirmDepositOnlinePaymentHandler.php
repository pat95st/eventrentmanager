<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Deposit\DepositPaymentGatewayRegistry;
use App\Application\OnlinePayment\PaymentGatewayException;
use App\Domain\Deposit\DepositOnlinePayment;
use App\Domain\Deposit\DepositOnlinePaymentRepositoryInterface;
use App\Domain\Deposit\DepositOnlinePaymentStatus;
use App\Domain\Deposit\DepositTransactionRepositoryInterface;
use App\Domain\Deposit\DepositTransactionType;
use App\Domain\Deposit\Money;
use App\Domain\Exception\NotFoundException;
use App\Domain\OnlinePayment\OnlinePaymentSettingsRepositoryInterface;
use DateTimeImmutable;

/**
 * Idempotent: a payment that already holds money (or was closed) is returned
 * unchanged, so return redirect and webhook may both arrive. On success the
 * ledger gets an "authorized" (PayPal) or "collected" (SumUp) entry.
 */
final class ConfirmDepositOnlinePaymentHandler implements CommandHandlerInterface
{
    use BooksDepositTransactions;

    public function __construct(
        private readonly DepositOnlinePaymentRepositoryInterface $payments,
        private readonly OnlinePaymentSettingsRepositoryInterface $settings,
        private readonly DepositPaymentGatewayRegistry $gateways,
        private readonly DepositTransactionRepositoryInterface $transactions,
    ) {
    }

    public function handle(CommandInterface $command): DepositOnlinePayment
    {
        assert($command instanceof ConfirmDepositOnlinePayment);

        $payment = $this->findPayment($command);
        if ($payment->status->holdsMoney() || $payment->status === DepositOnlinePaymentStatus::Closed || $payment->providerReference === null) {
            return $payment;
        }

        try {
            $result = $this->gateways->get($payment->provider)->confirmDeposit($this->settings->get(), $payment->providerReference);
        } catch (PaymentGatewayException $e) {
            error_log('[Materialverleih] Deposit payment could not be confirmed: ' . $e->getMessage());

            return $payment;
        }

        $now = new DateTimeImmutable();
        if ($result->status->holdsMoney()) {
            if (!$this->amountMatches($payment, $result->amount, $result->currency)) {
                $payment->status = DepositOnlinePaymentStatus::Failed;
                $payment->failureReason = sprintf(
                    'Betrag (%s %s) weicht vom erwarteten Betrag (%s %s) ab — bitte beim Zahlungsanbieter prüfen.',
                    $result->amount ?? '?',
                    $result->currency ?? '?',
                    $payment->amount,
                    $payment->currency,
                );
                $payment->transactionId = $result->transactionId;
                $payment->updatedAt = $now;
                $this->payments->save($payment);

                return $payment;
            }

            $payment->status = $result->status;
            $payment->transactionId = $result->transactionId;
            $payment->expiresAt = $result->expiresAt;
            $payment->failureReason = null;
            $payment->completedAt = $now;
            $payment->updatedAt = $now;
            $this->payments->save($payment);

            $type = $result->status === DepositOnlinePaymentStatus::Authorized ? DepositTransactionType::Authorized : DepositTransactionType::Collected;
            $this->transactions->add($this->entry(
                $payment->depositId,
                $type,
                (int) Money::toCents($payment->amount),
                $payment->method(),
                null,
                $payment->id,
                $result->transactionId,
                $type === DepositTransactionType::Authorized ? 'Online vorautorisiert' : 'Online bezahlt',
            ));

            return $payment;
        }

        if ($result->status === DepositOnlinePaymentStatus::Failed || $result->status === DepositOnlinePaymentStatus::Cancelled) {
            $payment->status = $result->status;
            $payment->failureReason = $result->message !== null ? mb_substr($result->message, 0, 500) : null;
            $payment->updatedAt = $now;
            $this->payments->save($payment);
        }

        return $payment;
    }

    private function findPayment(ConfirmDepositOnlinePayment $command): DepositOnlinePayment
    {
        $payment = null;
        if ($command->paymentId !== null) {
            $payment = $this->payments->findById($command->paymentId);
            if (
                $payment !== null && $command->providerReference !== null
                && ($payment->provider !== $command->provider || $payment->providerReference !== $command->providerReference)
            ) {
                $payment = null;
            }
        } elseif ($command->provider !== null && $command->providerReference !== null) {
            $payment = $this->payments->findByProviderReference($command->provider, $command->providerReference);
        }

        return $payment ?? throw new NotFoundException('Zahlung wurde nicht gefunden.');
    }

    private function amountMatches(DepositOnlinePayment $payment, ?string $amount, ?string $currency): bool
    {
        if ($amount === null) {
            return true;
        }
        if ($currency !== null && strtoupper($currency) !== strtoupper($payment->currency)) {
            return false;
        }

        return abs((float) $amount - (float) $payment->amount) < 0.005;
    }
}
