<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

interface DepositTransactionRepositoryInterface
{
    public function add(DepositTransaction $transaction): void;

    public function findById(string $id): ?DepositTransaction;

    /** @return DepositTransaction[] oldest first */
    public function findByDeposit(string $depositId): array;

    /** @return DepositTransaction[] offsets and their reversals of an invoice */
    public function findByInvoice(string $invoiceId): array;
}
