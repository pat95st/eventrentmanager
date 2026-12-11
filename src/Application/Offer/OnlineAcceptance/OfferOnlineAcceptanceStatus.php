<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Domain\Offer\OfferCustomerResponse;
use App\Domain\Settings\RentalTermsVersion;

final class OfferOnlineAcceptanceStatus
{
    public function __construct(
        public readonly bool $enabled,
        // Public link, null if none was created yet or no base URL is set.
        public readonly ?string $url,
        public readonly bool $baseUrlConfigured,
        // Why a customer could not answer the offer online right now, null = possible.
        public readonly ?string $blockedReason,
        public readonly bool $canOfferLink,
        /** @var OfferCustomerResponse[] newest first */
        public readonly array $responses,
        /** @var array<string, RentalTermsVersion> terms versions referenced by the responses, by id */
        public readonly array $termsVersions,
        // Draft offers already have a link, but customers only see it once the offer is sent.
        public readonly bool $isDraft = false,
    ) {
    }
}
