<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandInterface;

/**
 * Offsets (part of) the deposit against a damage invoice of the same event.
 * Without $onlinePaymentId the manually collected deposit is used, otherwise
 * that online payment (PayPal: capture + release the rest).
 */
final class OffsetDeposit implements CommandInterface
{
    public function __construct(
        public readonly string $rentalId,
        public readonly string $invoiceId,
        public readonly ?string $amount,
        public readonly ?string $onlinePaymentId = null,
        public readonly ?string $note = null,
        public readonly ?string $userId = null,
        public readonly ?string $userName = null,
    ) {
    }
}
