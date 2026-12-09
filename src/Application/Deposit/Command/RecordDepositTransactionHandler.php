<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Deposit\DepositService;
use App\Domain\Deposit\DepositMethod;
use App\Domain\Deposit\DepositTransaction;
use App\Domain\Deposit\DepositTransactionRepositoryInterface;
use App\Domain\Deposit\DepositTransactionType;
use App\Domain\Deposit\Money;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Collect or refund a deposit manually. A refund can never exceed what was
 * collected manually: online deposits are refunded or released through
 * their provider (RefundDepositOnlinePayment / ReleaseDepositAuthorization).
 * Returns the id of the new ledger entry (for the receipt).
 */
final class RecordDepositTransactionHandler implements CommandHandlerInterface
{
    use ParsesDepositInput;

    public function __construct(
        private readonly RentalRepositoryInterface $rentals,
        private readonly DepositService $service,
        private readonly DepositTransactionRepositoryInterface $transactions,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof RecordDepositTransaction);

        $rental = $this->rentals->findById($command->rentalId)
            ?? throw new NotFoundException('Veranstaltung wurde nicht gefunden.');

        $errors = [];
        $type = DepositTransactionType::tryFrom($command->type);
        if ($type !== DepositTransactionType::Collected && $type !== DepositTransactionType::Refunded) {
            $errors['type'] = 'Unbekannte Buchungsart.';
        }
        $method = DepositMethod::tryFrom($command->method);
        if ($method === null || !$method->isManual()) {
            $errors['method'] = 'Bitte eine Zahlungsart wählen (bar, Überweisung oder Kartenterminal).';
        }
        $amount = $this->parseAmount($command->amount, 'amount', $errors);
        $cents = Money::toCents($amount);
        if (!isset($errors['amount']) && ($cents === null || $cents <= 0)) {
            $errors['amount'] = 'Bitte einen Betrag größer 0 angeben.';
        }
        $bookedOn = new DateTimeImmutable('today');
        if ($this->nullIfBlank($command->bookedOn) !== null) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $command->bookedOn);
            if ($parsed === false) {
                $errors['booked_on'] = 'Bitte ein gültiges Datum angeben.';
            } else {
                $bookedOn = $parsed;
            }
        }
        if ($errors === [] && $type === DepositTransactionType::Refunded) {
            $available = $this->service->overview($rental)->ledger->securedManually();
            if ($cents > $available) {
                $errors['amount'] = 'Es sind nur ' . Money::format(max(0, $available)) . ' bar, per Überweisung oder am Terminal hinterlegt. Online-Kautionen werden über den Zahlungsanbieter erstattet bzw. freigegeben.';
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $deposit = $this->service->depositFor($rental);
        $transaction = new DepositTransaction(
            id: Uuid::v4(),
            depositId: $deposit->id,
            type: $type,
            amount: (string) $amount,
            method: $method,
            invoiceId: null,
            onlinePaymentId: null,
            reversesId: null,
            reference: $this->nullIfBlank($command->reference) !== null ? mb_substr((string) $command->reference, 0, 255) : null,
            note: $this->nullIfBlank($command->note) !== null ? mb_substr((string) $command->note, 0, 500) : null,
            bookedOn: $bookedOn,
            createdByUserId: $command->userId,
            createdByName: $command->userName,
            createdAt: new DateTimeImmutable(),
        );
        $this->transactions->add($transaction);

        return $transaction->id;
    }
}
