<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

/**
 * Evaluation of the ledger entries of one deposit (all amounts in cents).
 * A reversal cancels the reversed entry; reversed entries and their
 * reversals are left out of every sum.
 */
final class DepositLedger
{
    /** @var array<string, DepositTransaction> */
    private array $byId = [];
    /** @var array<string, true> */
    private array $reversed = [];

    /** @param DepositTransaction[] $transactions */
    public function __construct(private readonly array $transactions)
    {
        foreach ($transactions as $transaction) {
            $this->byId[$transaction->id] = $transaction;
            if ($transaction->type === DepositTransactionType::Reversal && $transaction->reversesId !== null) {
                $this->reversed[$transaction->reversesId] = true;
            }
        }
    }

    /** @return DepositTransaction[] */
    public function transactions(): array
    {
        return $this->transactions;
    }

    public function isReversed(string $transactionId): bool
    {
        return isset($this->reversed[$transactionId]);
    }

    /** @return DepositTransaction[] entries that count (not reversed, no reversals) */
    public function effective(): array
    {
        return array_values(array_filter(
            $this->transactions,
            fn (DepositTransaction $t) => $t->type !== DepositTransactionType::Reversal && !$this->isReversed($t->id),
        ));
    }

    /** Collected plus pre-authorized minus refunded, offset and released. */
    public function secured(): int
    {
        $sum = 0;
        foreach ($this->effective() as $transaction) {
            $sum += $transaction->type->sign() * $transaction->cents();
        }

        return $sum;
    }

    public function sumOf(DepositTransactionType $type): int
    {
        $sum = 0;
        foreach ($this->effective() as $transaction) {
            if ($transaction->type === $type) {
                $sum += $transaction->cents();
            }
        }

        return $sum;
    }

    /** What is left of an online payment (amount minus refunds, offsets and releases booked on it). */
    public function remainingOf(DepositOnlinePayment $payment): int
    {
        $sum = 0;
        foreach ($this->effective() as $transaction) {
            if ($transaction->onlinePaymentId === $payment->id) {
                $sum += $transaction->type->sign() * $transaction->cents();
            }
        }

        return max(0, $sum);
    }

    /** Secured amount that is not tied to an online payment (cash, transfer, terminal). */
    public function securedManually(): int
    {
        $sum = 0;
        foreach ($this->effective() as $transaction) {
            if ($transaction->onlinePaymentId === null) {
                $sum += $transaction->type->sign() * $transaction->cents();
            }
        }

        return $sum;
    }

    public function offsetForInvoice(string $invoiceId): int
    {
        $sum = 0;
        foreach ($this->effective() as $transaction) {
            if ($transaction->type === DepositTransactionType::Offset && $transaction->invoiceId === $invoiceId) {
                $sum += $transaction->cents();
            }
        }

        return $sum;
    }

    public function isEmpty(): bool
    {
        return $this->transactions === [];
    }

    public function find(string $id): ?DepositTransaction
    {
        return $this->byId[$id] ?? null;
    }
}
