<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Domain\Offer\Offer;
use App\Domain\Offer\OfferStatus;
use DateTimeImmutable;

/**
 * Conditions for responding to an offer online (Migration 205): the offer
 * must be sent, online acceptance must be enabled for it, it needs a
 * customer and a period (an event can only be created with both) and must
 * not be past its validity date. If a condition is not met, the customer
 * only sees the offer read-only.
 */
final class OfferAcceptanceEligibility
{
    /** Reason shown to the customer why the offer cannot be answered online, null if it can. */
    public static function blockedReason(Offer $offer, ?DateTimeImmutable $today = null): ?string
    {
        $today ??= new DateTimeImmutable('today');

        return match (true) {
            $offer->status === OfferStatus::Accepted => 'Dieses Angebot wurde bereits angenommen.',
            $offer->status === OfferStatus::Declined => 'Dieses Angebot wurde abgelehnt.',
            $offer->status !== OfferStatus::Sent => 'Dieses Angebot kann derzeit nicht online angenommen werden.',
            !$offer->onlineAcceptanceEnabled => 'Für dieses Angebot ist keine Online-Annahme vorgesehen.',
            $offer->customerId === null, $offer->startDate === null, $offer->endDate === null => 'Dieses Angebot kann nicht online angenommen werden.',
            $offer->validUntil !== null && $offer->validUntil < $today => 'Dieses Angebot ist nicht mehr gültig (gültig bis ' . $offer->validUntil->format('d.m.Y') . ').',
            default => null,
        };
    }

    /**
     * Whether a link exists for staff (offer page, PDF QR code): drafts
     * included, because the offer is usually prepared before it is sent;
     * customers can open it only once the offer is sent.
     */
    public static function canHaveLink(Offer $offer): bool
    {
        return $offer->onlineAcceptanceEnabled
            && $offer->customerId !== null
            && $offer->startDate !== null
            && $offer->endDate !== null
            && in_array($offer->status, [OfferStatus::Draft, OfferStatus::Sent, OfferStatus::Accepted], true);
    }

    /**
     * Whether the public link is handed out (offer email, internal page).
     * Draft offers are never visible to customers, so the link only exists
     * once the offer is marked as sent.
     */
    public static function canOfferLink(Offer $offer): bool
    {
        return $offer->onlineAcceptanceEnabled
            && $offer->customerId !== null
            && $offer->startDate !== null
            && $offer->endDate !== null
            && in_array($offer->status, [OfferStatus::Sent, OfferStatus::Accepted], true);
    }
}
