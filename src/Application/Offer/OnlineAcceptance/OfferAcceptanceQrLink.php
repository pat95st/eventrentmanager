<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Domain\Offer\Offer;
use App\Domain\Offer\OfferAcceptanceSettingsRepositoryInterface;
use App\Domain\Offer\OfferStatus;

/**
 * Decides whether an offer PDF carries the online acceptance QR code and
 * returns its URL. Draft offers get the code as well, because the PDF is
 * usually created before the offer is marked as sent; the link works from
 * the moment the offer is sent. Accepted, declined and expired offers get
 * none.
 */
final class OfferAcceptanceQrLink
{
    public function __construct(
        private readonly OfferAcceptanceSettingsRepositoryInterface $settings,
        private readonly OfferAcceptanceTokenIssuer $tokens,
        private readonly OfferAcceptanceUrlBuilder $urls,
    ) {
    }

    public function urlFor(Offer $offer): ?string
    {
        if (
            !$offer->onlineAcceptanceEnabled
            || $offer->customerId === null
            || $offer->startDate === null
            || $offer->endDate === null
            || !in_array($offer->status, [OfferStatus::Draft, OfferStatus::Sent], true)
            || !$this->settings->get()->pdfQrCodeEnabled
            || !$this->urls->isConfigured()
        ) {
            return null;
        }

        return $this->urls->url($this->tokens->issue($offer->id));
    }
}
