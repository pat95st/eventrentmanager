<?php

declare(strict_types=1);

namespace App\Domain\Subrental;

use DateTimeImmutable;

/**
 * Foreign quantity of one subrental position handed out to one event and
 * taken back from the customer (no inventory numbers involved).
 */
final class SubrentalIssue
{
    public function __construct(
        public readonly string $id,
        public readonly string $rentalId,
        public readonly string $subrentalItemId,
        public readonly string $articleId,
        public int $quantityIssued,
        public int $quantityReturned,
        public readonly DateTimeImmutable $issuedAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    /** Pieces still with the customer (or missing). */
    public function outstanding(): int
    {
        return max(0, $this->quantityIssued - $this->quantityReturned);
    }
}
