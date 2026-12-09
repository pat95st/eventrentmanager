<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

use DateTimeImmutable;

/**
 * Deposit of one event (migration 194). Created on the first action (manual
 * amount, payment link, booking); the required amount itself is calculated,
 * see App\Application\Deposit\DepositCalculator.
 */
final class Deposit
{
    public function __construct(
        public readonly string $id,
        public readonly string $rentalId,
        public ?string $amountOverride,
        public ?string $overrideReason,
        public ?string $paymentToken,
        public ?string $note,
        public readonly DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }
}
