<?php

declare(strict_types=1);

namespace App\Domain\Offer;

use DateTimeImmutable;

/**
 * Response of a customer through the public offer page (Migration 205):
 * acceptance, decline or change request. Kept as evidence and never
 * changed: an acceptance stores the typed name, the accepted rental terms
 * version, IP address, user agent and a snapshot of the offer (positions and
 * totals as JSON, see OfferSnapshot) at the time of acceptance.
 */
final class OfferCustomerResponse
{
    public function __construct(
        public readonly string $id,
        public readonly string $offerId,
        public readonly OfferCustomerResponseKind $kind,
        public readonly ?string $signerName,
        public readonly ?string $message,
        public readonly ?string $termsVersionId,
        public readonly ?string $offerSnapshot,
        public readonly ?string $orderConfirmationId,
        public readonly ?string $rentalId,
        public readonly ?string $ipAddress,
        public readonly ?string $userAgent,
        public readonly DateTimeImmutable $createdAt,
    ) {
    }

    /** @return array<string, mixed>|null */
    public function snapshotData(): ?array
    {
        if ($this->offerSnapshot === null) {
            return null;
        }

        $data = json_decode($this->offerSnapshot, true);

        return is_array($data) ? $data : null;
    }
}
