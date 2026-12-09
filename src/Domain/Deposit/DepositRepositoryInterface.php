<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

interface DepositRepositoryInterface
{
    public function save(Deposit $deposit): void;

    public function findById(string $id): ?Deposit;

    public function findByRental(string $rentalId): ?Deposit;

    public function findByPaymentToken(string $token): ?Deposit;

    /** @return Deposit[] */
    public function findAll(): array;

    /**
     * Damage invoices of an event (kind = damage, source_rental_id), oldest first.
     *
     * @return string[] invoice ids
     */
    public function damageInvoiceIds(string $rentalId): array;
}
