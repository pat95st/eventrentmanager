<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Application\Offer\Query\OfferDetail;
use App\Domain\Offer\OfferCustomerResponse;
use App\Domain\OrderConfirmation\OrderConfirmation;
use App\Domain\Settings\RentalTermsVersion;

final class OfferAcceptancePage
{
    public function __construct(
        public readonly OfferDetail $detail,
        public readonly string $token,
        // Why the offer cannot be answered online; null = accept/decline/change possible.
        public readonly ?string $blockedReason,
        // Terms the customer has to confirm (current version) or, after the
        // acceptance, the version that was accepted.
        public readonly ?RentalTermsVersion $termsVersion,
        public readonly ?OfferCustomerResponse $acceptance,
        public readonly ?OrderConfirmation $orderConfirmation,
        /** @var OfferCustomerResponse[] newest first */
        public readonly array $responses,
        public readonly string $companyName,
    ) {
    }

    public function canRespond(): bool
    {
        return $this->blockedReason === null;
    }
}
