<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

use App\Domain\OnlinePayment\OnlinePaymentProvider;
use DateTimeImmutable;

/** Deposit paid via the public payment link (migration 193). */
final class DepositOnlinePayment
{
    public function __construct(
        public readonly string $id,
        public readonly string $depositId,
        public readonly OnlinePaymentProvider $provider,
        public ?string $providerReference,
        public ?string $transactionId,
        public readonly string $amount,
        public readonly string $currency,
        public DepositOnlinePaymentStatus $status,
        public ?string $failureReason,
        public ?DateTimeImmutable $expiresAt,
        public readonly DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?DateTimeImmutable $completedAt = null,
    ) {
    }

    public function isAuthorization(): bool
    {
        return $this->provider === OnlinePaymentProvider::PayPal;
    }

    public function isExpired(DateTimeImmutable $now): bool
    {
        return $this->status === DepositOnlinePaymentStatus::Authorized && $this->expiresAt !== null && $this->expiresAt < $now;
    }

    public function method(): DepositMethod
    {
        return $this->provider === OnlinePaymentProvider::PayPal ? DepositMethod::PayPal : DepositMethod::SumUpOnline;
    }
}
