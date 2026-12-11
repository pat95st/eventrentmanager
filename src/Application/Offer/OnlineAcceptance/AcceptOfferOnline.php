<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Application\Command\CommandInterface;

/** Customer accepts an offer through the public offer link (Migration 205). */
final class AcceptOfferOnline implements CommandInterface
{
    public function __construct(
        public readonly string $token,
        public readonly string $signerName,
        public readonly bool $termsAccepted,
        // Terms version shown to the customer; must still be the current one.
        public readonly ?string $termsVersionId,
        public readonly ?string $ipAddress = null,
        public readonly ?string $userAgent = null,
        // Additional recipient of the order confirmation mail (portal user).
        public readonly ?string $customerCopyAddress = null,
    ) {
    }
}
