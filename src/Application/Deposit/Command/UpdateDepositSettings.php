<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandInterface;

/** Raw form input; $private/$business: keys required (bool), fixed_amount, rounding, min_amount, max_amount. */
final class UpdateDepositSettings implements CommandInterface
{
    /**
     * @param array<string, mixed> $private
     * @param array<string, mixed> $business
     */
    public function __construct(
        public readonly bool $enabled,
        public readonly string $issuePolicy,
        public readonly array $private,
        public readonly array $business,
        public readonly ?string $documentNote,
        public readonly ?string $refundHint,
    ) {
    }
}
