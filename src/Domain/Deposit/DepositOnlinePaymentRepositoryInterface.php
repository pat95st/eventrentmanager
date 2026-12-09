<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

use App\Domain\OnlinePayment\OnlinePaymentProvider;

interface DepositOnlinePaymentRepositoryInterface
{
    public function save(DepositOnlinePayment $payment): void;

    public function findById(string $id): ?DepositOnlinePayment;

    public function findByProviderReference(OnlinePaymentProvider $provider, string $reference): ?DepositOnlinePayment;

    /** @return DepositOnlinePayment[] newest first */
    public function findByDeposit(string $depositId): array;
}
