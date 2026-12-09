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
use App\Domain\Deposit\Money;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\OnlinePayment\OnlinePaymentSettingsRepositoryInterface;
use DateTimeImmutable;

/** Returns the deposit id. */
final class RefundDepositOnlinePaymentHandler implements CommandHandlerInterface
{
    use ParsesDepositInput;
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
        assert($command instanceof RefundDepositOnlinePayment);

        $payment = $this->payments->findById($command->onlinePaymentId)
            ?? throw new NotFoundException('Online-Kaution wurde nicht gefunden.');
        if ($payment->isAuthorization() || $payment->status !== DepositOnlinePaymentStatus::Completed) {
            throw new ValidationException(['online_payment_id' => 'Nur eine online bezahlte Kaution kann erstattet werden (PayPal-Vorautorisierungen werden freigegeben).']);
        }
        $errors = [];
        $cents = Money::toCents($this->parseAmount($command->amount, 'amount', $errors));
        if ($errors === [] && ($cents === null || $cents <= 0)) {
            $errors['amount'] = 'Bitte einen Betrag größer 0 angeben.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $remaining = (new DepositLedger($this->transactions->findByDeposit($payment->depositId)))->remainingOf($payment);
        if ($cents > $remaining) {
            throw new ValidationException(['amount' => 'Von dieser Online-Kaution sind nur noch ' . Money::format($remaining) . ' verfügbar.']);
        }

        try {
            $this->gateways->get($payment->provider)->refundDeposit($this->settings->get(), (string) $payment->transactionId, Money::fromCents($cents), $payment->currency);
        } catch (PaymentGatewayException $e) {
            error_log('[Materialverleih] Deposit refund failed: ' . $e->getMessage());
            throw new ValidationException(['amount' => 'Der Zahlungsanbieter hat die Erstattung abgelehnt: ' . $e->getMessage()]);
        }

        $this->transactions->add($this->entry($payment->depositId, DepositTransactionType::Refunded, $cents, $payment->method(), null, $payment->id, $payment->transactionId, 'Über den Zahlungsanbieter erstattet', $command->userId, $command->userName));
        if ($remaining - $cents === 0) {
            $payment->status = DepositOnlinePaymentStatus::Closed;
        }
        $payment->updatedAt = new DateTimeImmutable();
        $this->payments->save($payment);

        return $payment->depositId;
    }
}
