<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

use DateTimeImmutable;

/** Ledger entry of a deposit (append-only; corrected by a reversal entry). */
final class DepositTransaction
{
    public function __construct(
        public readonly string $id,
        public readonly string $depositId,
        public readonly DepositTransactionType $type,
        public readonly string $amount,
        public readonly ?DepositMethod $method,
        public readonly ?string $invoiceId,
        public readonly ?string $onlinePaymentId,
        public readonly ?string $reversesId,
        public readonly ?string $reference,
        public readonly ?string $note,
        public readonly DateTimeImmutable $bookedOn,
        public readonly ?string $createdByUserId,
        public readonly ?string $createdByName,
        public readonly DateTimeImmutable $createdAt,
    ) {
    }

    public function cents(): int
    {
        return (int) Money::toCents($this->amount);
    }

    /** Manual entries can be reversed; online bookings are changed through the provider. */
    public function isReversible(): bool
    {
        return $this->type !== DepositTransactionType::Reversal && $this->onlinePaymentId === null;
    }
}
