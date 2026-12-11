<?php

declare(strict_types=1);

namespace App\Domain\Offer;

use DateTimeImmutable;

/**
 * Token of the public link through which a customer views and accepts an
 * offer (Migration 205), analogous to RentalCustomerChecklistToken: one
 * token per offer, stored in plain text so staff can show the link again.
 * "Regenerate" replaces the token and thereby invalidates the old link.
 */
final class OfferAcceptanceToken
{
    public function __construct(
        public readonly string $id,
        public readonly string $offerId,
        public readonly string $token,
        public readonly DateTimeImmutable $createdAt,
    ) {
    }
}
