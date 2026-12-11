<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Offer\OfferCustomerResponseRepositoryInterface;
use App\Domain\Offer\OfferRepositoryInterface;
use App\Domain\Settings\RentalTermsVersionRepositoryInterface;

final class GetOfferOnlineAcceptanceStatusHandler implements QueryHandlerInterface
{
    public function __construct(
        private readonly OfferRepositoryInterface $offers,
        private readonly OfferAcceptanceTokenIssuer $issuer,
        private readonly OfferAcceptanceUrlBuilder $urls,
        private readonly OfferCustomerResponseRepositoryInterface $responses,
        private readonly RentalTermsVersionRepositoryInterface $termsVersions,
    ) {
    }

    public function handle(QueryInterface $query): OfferOnlineAcceptanceStatus
    {
        assert($query instanceof GetOfferOnlineAcceptanceStatus);

        $offer = $this->offers->findById($query->offerId);
        if ($offer === null) {
            throw new NotFoundException("Angebot \"{$query->offerId}\" wurde nicht gefunden.");
        }

        $configured = $this->urls->isConfigured();
        $token = $this->issuer->existing($offer->id);
        // The link is created on first view, so staff can copy it right away
        // (also for drafts: the link starts working once the offer is sent).
        if ($token === null && $configured && OfferAcceptanceEligibility::canHaveLink($offer)) {
            $token = $this->issuer->issue($offer->id);
        }
        $responses = $this->responses->findByOffer($offer->id);

        $versions = [];
        foreach ($responses as $response) {
            if ($response->termsVersionId !== null && !isset($versions[$response->termsVersionId])) {
                $version = $this->termsVersions->findById($response->termsVersionId);
                if ($version !== null) {
                    $versions[$version->id] = $version;
                }
            }
        }

        return new OfferOnlineAcceptanceStatus(
            enabled: $offer->onlineAcceptanceEnabled,
            url: $token !== null && $configured ? $this->urls->url($token) : null,
            baseUrlConfigured: $configured,
            blockedReason: OfferAcceptanceEligibility::blockedReason($offer),
            canOfferLink: OfferAcceptanceEligibility::canOfferLink($offer),
            responses: $responses,
            termsVersions: $versions,
            isDraft: $offer->status === \App\Domain\Offer\OfferStatus::Draft,
        );
    }

}
