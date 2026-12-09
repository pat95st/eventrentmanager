<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Deposit\DepositPaymentGatewayRegistry;
use App\Application\Deposit\DepositService;
use App\Application\OnlinePayment\PayableInvoiceLookupInterface;
use App\Application\OnlinePayment\PaymentGatewayException;
use App\Domain\Deposit\DepositMethod;
use App\Domain\Deposit\DepositOnlinePaymentRepositoryInterface;
use App\Domain\Deposit\DepositOnlinePaymentStatus;
use App\Domain\Deposit\DepositTransactionRepositoryInterface;
use App\Domain\Deposit\DepositTransactionType;
use App\Domain\Deposit\Money;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Invoice\InvoiceKind;
use App\Domain\Invoice\InvoiceRepositoryInterface;
use App\Domain\Invoice\InvoiceStatus;
use App\Domain\OnlinePayment\OnlinePaymentSettingsRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use DateTimeImmutable;

/**
 * Offsetting reduces the payable amount of the damage invoice (the PDF shows
 * "abzüglich verrechnete Kaution"). A sent invoice that is fully covered
 * afterwards is marked paid.
 */
final class OffsetDepositHandler implements CommandHandlerInterface
{
    use ParsesDepositInput;
    use BooksDepositTransactions;

    public function __construct(
        private readonly RentalRepositoryInterface $rentals,
        private readonly DepositService $service,
        private readonly DepositTransactionRepositoryInterface $transactions,
        private readonly DepositOnlinePaymentRepositoryInterface $onlinePayments,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly PayableInvoiceLookupInterface $payableInvoices,
        private readonly OnlinePaymentSettingsRepositoryInterface $onlineSettings,
        private readonly DepositPaymentGatewayRegistry $gateways,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof OffsetDeposit);

        $rental = $this->rentals->findById($command->rentalId)
            ?? throw new NotFoundException('Veranstaltung wurde nicht gefunden.');
        $invoice = $this->invoices->findById($command->invoiceId);
        if ($invoice === null || $invoice->kind !== InvoiceKind::Damage || $invoice->sourceRentalId !== $rental->id) {
            throw new ValidationException(['invoice_id' => 'Bitte eine Schadensrechnung dieser Veranstaltung wählen.']);
        }
        if (!in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Sent], true)) {
            throw new ValidationException(['invoice_id' => 'Mit einer bezahlten oder stornierten Rechnung kann nicht verrechnet werden.']);
        }

        $errors = [];
        $cents = Money::toCents($this->parseAmount($command->amount, 'amount', $errors));
        if ($errors === [] && ($cents === null || $cents <= 0)) {
            $errors['amount'] = 'Bitte einen Betrag größer 0 angeben.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $payable = $this->payableInvoices->find($invoice->id);
        $open = (int) Money::toCents($payable?->amountDue ?? '0');
        if ($cents > $open) {
            throw new ValidationException(['amount' => 'Auf der Rechnung sind nur noch ' . Money::format($open) . ' offen.']);
        }

        $overview = $this->service->overview($rental);
        $deposit = $overview->deposit ?? throw new ValidationException(['amount' => 'Für diese Veranstaltung ist keine Kaution hinterlegt.']);
        $ledger = $overview->ledger;

        if ($command->onlinePaymentId === null || $command->onlinePaymentId === '') {
            $pool = $ledger->securedManually();
            if ($cents > $pool) {
                throw new ValidationException(['amount' => 'Es sind nur ' . Money::format(max(0, $pool)) . ' bar, per Überweisung oder am Terminal hinterlegt.']);
            }
            $method = null;
            foreach (array_reverse($ledger->effective()) as $transaction) {
                if ($transaction->type === DepositTransactionType::Collected && $transaction->onlinePaymentId === null) {
                    $method = $transaction->method;
                    break;
                }
            }
            $this->transactions->add($this->entry($deposit->id, DepositTransactionType::Offset, $cents, $method, $invoice->id, null, $invoice->invoiceNumber, $command->note, $command->userId, $command->userName));
        } else {
            $payment = $this->onlinePayments->findById($command->onlinePaymentId);
            if ($payment === null || $payment->depositId !== $deposit->id || !$payment->status->holdsMoney()) {
                throw new ValidationException(['online_payment_id' => 'Diese Online-Kaution kann nicht verrechnet werden.']);
            }
            $now = new DateTimeImmutable();
            $remaining = $ledger->remainingOf($payment);
            if ($cents > $remaining) {
                throw new ValidationException(['amount' => 'Von dieser Online-Kaution sind nur noch ' . Money::format($remaining) . ' verfügbar.']);
            }

            if ($payment->isAuthorization()) {
                if ($payment->isExpired($now)) {
                    throw new ValidationException(['online_payment_id' => 'Die PayPal-Vorautorisierung ist abgelaufen und kann nicht mehr eingezogen werden.']);
                }
                try {
                    $captureId = $this->gateways->get($payment->provider)->captureDeposit($this->onlineSettings->get(), (string) $payment->transactionId, Money::fromCents($cents), $payment->currency);
                } catch (PaymentGatewayException $e) {
                    error_log('[Materialverleih] Deposit capture failed: ' . $e->getMessage());
                    throw new ValidationException(['online_payment_id' => 'PayPal hat den Einzug abgelehnt: ' . $e->getMessage()]);
                }
                $this->transactions->add($this->entry($deposit->id, DepositTransactionType::Offset, $cents, DepositMethod::PayPal, $invoice->id, $payment->id, $captureId, $command->note, $command->userId, $command->userName));
                // A PayPal authorization is captured only once (final_capture): the rest is released.
                if ($remaining - $cents > 0) {
                    $this->transactions->add($this->entry($deposit->id, DepositTransactionType::Released, $remaining - $cents, DepositMethod::PayPal, null, $payment->id, null, 'Restbetrag beim Einzug freigegeben', $command->userId, $command->userName));
                }
                $payment->status = DepositOnlinePaymentStatus::Closed;
            } else {
                $this->transactions->add($this->entry($deposit->id, DepositTransactionType::Offset, $cents, $payment->method(), $invoice->id, $payment->id, $invoice->invoiceNumber, $command->note, $command->userId, $command->userName));
                if ($remaining - $cents === 0) {
                    $payment->status = DepositOnlinePaymentStatus::Closed;
                }
            }
            $payment->updatedAt = $now;
            $this->onlinePayments->save($payment);
        }

        if ($invoice->status === InvoiceStatus::Sent && $cents === $open) {
            $now = new DateTimeImmutable();
            $invoice->status = InvoiceStatus::Paid;
            $invoice->paidAt = $now;
            $invoice->updatedAt = $now;
            $this->invoices->save($invoice);
        }

        return null;
    }
}
