<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\Deposit\Deposit;
use App\Domain\Deposit\DepositTransaction;
use App\Domain\Deposit\DepositTransactionRepositoryInterface;

final class InMemoryDepositTransactionRepository implements DepositTransactionRepositoryInterface
{
    /** @var DepositTransaction[] */
    public array $transactions = [];

    public function add(DepositTransaction $transaction): void
    {
        $this->transactions[] = $transaction;
    }

    public function findById(string $id): ?DepositTransaction
    {
        foreach ($this->transactions as $transaction) {
            if ($transaction->id === $id) {
                return $transaction;
            }
        }

        return null;
    }

    public function findByDeposit(string $depositId): array
    {
        return array_values(array_filter($this->transactions, static fn (DepositTransaction $t) => $t->depositId === $depositId));
    }

    public function findByInvoice(string $invoiceId): array
    {
        return array_values(array_filter($this->transactions, static fn (DepositTransaction $t) => $t->invoiceId === $invoiceId));
    }
}
