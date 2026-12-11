<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Application\Command\CommandInterface;
use App\Domain\Offer\OfferCustomerResponseKind;

/**
 * Customer declines an offer or asks for changes through the public offer
 * link (Migration 205). Acceptance has its own command (AcceptOfferOnline).
 */
final class RespondToOfferOnline implements CommandInterface
{
    public function __construct(
        public readonly string $token,
        public readonly OfferCustomerResponseKind $kind,
        public readonly ?string $message,
        public readonly ?string $ipAddress = null,
        public readonly ?string $userAgent = null,
    ) {
    }
}
