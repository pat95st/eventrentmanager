<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal;

use DateTimeImmutable;

/**
 * Signed-in browser of the customer portal (Migration 206). The cookie holds
 * a random token, the database only its SHA-256 hash. $email is the address
 * the sign-in link was sent to (customer or one of its contacts).
 */
final class CustomerPortalSession
{
    public function __construct(
        public readonly string $id,
        public readonly string $customerId,
        public readonly string $email,
        public readonly DateTimeImmutable $expiresAt,
        public readonly DateTimeImmutable $lastSeenAt,
    ) {
    }
}
