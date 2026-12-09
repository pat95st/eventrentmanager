<?php

declare(strict_types=1);

namespace App\Application\Deposit;

use App\Domain\Deposit\Deposit;
use App\Domain\Deposit\DepositLedger;
use App\Domain\Deposit\DepositOnlinePayment;
use App\Domain\Deposit\DepositTransactionType;
use App\Domain\Deposit\Money;
use App\Domain\Rental\Rental;

/** Deposit state of one event (required, secured, status). */
final class DepositOverview
{
    /** @param DepositOnlinePayment[] $onlinePayments */
    public function __construct(
        public readonly Rental $rental,
        public readonly ?Deposit $deposit,
        public readonly DepositRequirement $requirement,
        public readonly DepositLedger $ledger,
        public readonly array $onlinePayments,
        // all issued units are back (and at least one was issued)
        public readonly bool $materialReturned,
    ) {
    }

    public function securedCents(): int
    {
        return $this->ledger->secured();
    }

    /**
     * What the customer has provided: the amount still held plus what was
     * offset against damages (that money was provided, it is just used up).
     * Refunds and releases reduce it, so a refunded deposit is missing again.
     */
    public function providedCents(): int
    {
        return $this->securedCents() + $this->ledger->sumOf(DepositTransactionType::Offset);
    }

    /** Still to be paid (never negative). */
    public function outstandingCents(): int
    {
        return max(0, $this->requirement->cents - $this->providedCents());
    }

    public function status(): DepositStatus
    {
        $secured = $this->securedCents();
        if ($secured > 0) {
            if ($this->materialReturned) {
                return DepositStatus::ToRefund;
            }

            return $this->providedCents() >= $this->requirement->cents ? DepositStatus::Secured : DepositStatus::Partial;
        }
        if (!$this->ledger->isEmpty()) {
            return DepositStatus::Settled;
        }

        return $this->requirement->isRequired() ? DepositStatus::Open : DepositStatus::None;
    }

    /** Required but not (completely) secured. */
    public function isMissing(): bool
    {
        return $this->requirement->isRequired() && $this->providedCents() < $this->requirement->cents;
    }

    public function formattedRequired(): string
    {
        return Money::format($this->requirement->cents);
    }

    public function formattedSecured(): string
    {
        return Money::format($this->securedCents());
    }

    public function formattedOutstanding(): string
    {
        return Money::format($this->outstandingCents());
    }
}
