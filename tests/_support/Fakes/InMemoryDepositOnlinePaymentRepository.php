<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\Deposit\Deposit;
use App\Domain\Deposit\DepositOnlinePayment;
use App\Domain\Deposit\DepositOnlinePaymentRepositoryInterface;
use App\Domain\OnlinePayment\OnlinePaymentProvider;

final class InMemoryDepositOnlinePaymentRepository implements DepositOnlinePaymentRepositoryInterface
{
    /** @var array<string, DepositOnlinePayment> */
    public array $payments = [];

    public function save(DepositOnlinePayment $payment): void
    {
        $this->payments[$payment->id] = $payment;
    }

    public function findById(string $id): ?DepositOnlinePayment
    {
        return $this->payments[$id] ?? null;
    }

    public function findByProviderReference(OnlinePaymentProvider $provider, string $reference): ?DepositOnlinePayment
    {
        foreach ($this->payments as $payment) {
            if ($payment->provider === $provider && $payment->providerReference === $reference) {
                return $payment;
            }
        }

        return null;
    }

    public function findByDeposit(string $depositId): array
    {
        return array_values(array_filter($this->payments, static fn (DepositOnlinePayment $p) => $p->depositId === $depositId));
    }
}
