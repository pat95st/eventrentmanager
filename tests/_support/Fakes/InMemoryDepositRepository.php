<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\Deposit\Deposit;
use App\Domain\Deposit\DepositRepositoryInterface;

final class InMemoryDepositRepository implements DepositRepositoryInterface
{
    /** @var array<string, Deposit> */
    public array $deposits = [];
    /** @var array<string, string[]> rental id => damage invoice ids */
    public array $damageInvoices = [];

    public function save(Deposit $deposit): void
    {
        $this->deposits[$deposit->id] = $deposit;
    }

    public function findById(string $id): ?Deposit
    {
        return $this->deposits[$id] ?? null;
    }

    public function findByRental(string $rentalId): ?Deposit
    {
        foreach ($this->deposits as $deposit) {
            if ($deposit->rentalId === $rentalId) {
                return $deposit;
            }
        }

        return null;
    }

    public function findByPaymentToken(string $token): ?Deposit
    {
        foreach ($this->deposits as $deposit) {
            if ($deposit->paymentToken !== null && $deposit->paymentToken === $token) {
                return $deposit;
            }
        }

        return null;
    }

    public function findAll(): array
    {
        return array_values($this->deposits);
    }

    public function damageInvoiceIds(string $rentalId): array
    {
        return $this->damageInvoices[$rentalId] ?? [];
    }
}
