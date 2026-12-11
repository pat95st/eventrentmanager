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

        $token = $this->issuer->existing($offer->id);
        $configured = $this->urls->isConfigured();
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
        );
    }
}
