<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Deposit\DepositLedger;
use App\Domain\Deposit\DepositTransaction;
use App\Domain\Deposit\DepositTransactionRepositoryInterface;
use App\Domain\Deposit\DepositTransactionType;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Invoice\InvoiceRepositoryInterface;
use App\Domain\Invoice\InvoiceStatus;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Cancels a manual ledger entry with a reversal entry (the ledger stays
 * append-only). An offset can only be reversed while its invoice is a draft
 * or cancelled; a collection only if the rest still covers the refunds.
 * Returns the deposit id.
 */
final class ReverseDepositTransactionHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly DepositTransactionRepositoryInterface $transactions,
        private readonly InvoiceRepositoryInterface $invoices,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof ReverseDepositTransaction);

        $transaction = $this->transactions->findById($command->transactionId)
            ?? throw new NotFoundException('Buchung wurde nicht gefunden.');
        $ledger = new DepositLedger($this->transactions->findByDeposit($transaction->depositId));

        if (!$transaction->isReversible()) {
            throw new ValidationException(['transaction' => 'Diese Buchung kann nicht storniert werden (Online-Zahlungen werden über den Zahlungsanbieter geändert).']);
        }
        if ($ledger->isReversed($transaction->id)) {
            throw new ValidationException(['transaction' => 'Diese Buchung ist bereits storniert.']);
        }
        if ($transaction->type === DepositTransactionType::Offset && $transaction->invoiceId !== null) {
            $invoice = $this->invoices->findById($transaction->invoiceId);
            if ($invoice !== null && !in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Cancelled], true)) {
                throw new ValidationException(['transaction' => 'Die Verrechnung gehört zu einer versendeten Rechnung. Erst nach deren Stornierung kann sie storniert werden.']);
            }
        }
        if ($transaction->type->sign() > 0 && $ledger->securedManually() - $transaction->cents() < 0) {
            throw new ValidationException(['transaction' => 'Von diesem Betrag wurde bereits erstattet oder verrechnet. Bitte zuerst diese Buchungen stornieren.']);
        }

        $this->transactions->add(new DepositTransaction(
            id: Uuid::v4(),
            depositId: $transaction->depositId,
            type: DepositTransactionType::Reversal,
            amount: $transaction->amount,
            method: $transaction->method,
            invoiceId: $transaction->invoiceId,
            onlinePaymentId: null,
            reversesId: $transaction->id,
            reference: null,
            note: trim((string) $command->note) !== '' ? mb_substr(trim((string) $command->note), 0, 500) : null,
            bookedOn: new DateTimeImmutable('today'),
            createdByUserId: $command->userId,
            createdByName: $command->userName,
            createdAt: new DateTimeImmutable(),
        ));

        return $transaction->depositId;
    }
}
