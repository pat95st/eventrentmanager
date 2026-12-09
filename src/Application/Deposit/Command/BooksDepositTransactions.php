<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Domain\Deposit\DepositMethod;
use App\Domain\Deposit\DepositTransaction;
use App\Domain\Deposit\DepositTransactionType;
use App\Domain\Deposit\Money;
use App\Shared\Uuid;
use DateTimeImmutable;

trait BooksDepositTransactions
{
    private function entry(
        string $depositId,
        DepositTransactionType $type,
        int $cents,
        ?DepositMethod $method,
        ?string $invoiceId = null,
        ?string $onlinePaymentId = null,
        ?string $reference = null,
        ?string $note = null,
        ?string $userId = null,
        ?string $userName = null,
    ): DepositTransaction {
        return new DepositTransaction(
            id: Uuid::v4(),
            depositId: $depositId,
            type: $type,
            amount: Money::fromCents($cents),
            method: $method,
            invoiceId: $invoiceId,
            onlinePaymentId: $onlinePaymentId,
            reversesId: null,
            reference: $reference !== null ? mb_substr($reference, 0, 255) : null,
            note: $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null,
            bookedOn: new DateTimeImmutable('today'),
            createdByUserId: $userId,
            createdByName: $userName,
            createdAt: new DateTimeImmutable(),
        );
    }
}
