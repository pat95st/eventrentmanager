<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Application\Offer\Query\GetOffer;
use App\Application\Offer\Query\GetOfferHandler;
use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Offer\OfferAcceptanceTokenRepositoryInterface;
use App\Domain\Offer\OfferCustomerResponseRepositoryInterface;
use App\Domain\Offer\OfferStatus;
use App\Domain\OrderConfirmation\OrderConfirmationRepositoryInterface;
use App\Domain\OrderConfirmation\OrderConfirmationStatus;
use App\Domain\Settings\CompanySettingsRepositoryInterface;
use App\Domain\Settings\RentalTermsVersionRepositoryInterface;

/**
 * Unknown tokens and draft offers deliberately lead to the same "not found"
 * (no hint whether a token ever existed), see CustomerChecklistController.
 */
final class GetOfferAcceptancePageHandler implements QueryHandlerInterface
{
    public function __construct(
        private readonly OfferAcceptanceTokenRepositoryInterface $tokens,
        private readonly GetOfferHandler $getOffer,
        private readonly OfferCustomerResponseRepositoryInterface $responses,
        private readonly RentalTermsVersionRepositoryInterface $termsVersions,
        private readonly OrderConfirmationRepositoryInterface $orderConfirmations,
        private readonly CompanySettingsRepositoryInterface $companySettings,
    ) {
    }

    public function handle(QueryInterface $query): OfferAcceptancePage
    {
        assert($query instanceof GetOfferAcceptancePage);

        $token = $query->token !== '' ? $this->tokens->findByToken($query->token) : null;
        if ($token === null) {
            throw new NotFoundException('Dieses Angebot wurde nicht gefunden.');
        }

        try {
            $detail = $this->getOffer->handle(new GetOffer($token->offerId));
        } catch (NotFoundException) {
            throw new NotFoundException('Dieses Angebot wurde nicht gefunden.');
        }
        if ($detail->offer->status === OfferStatus::Draft) {
            throw new NotFoundException('Dieses Angebot wurde nicht gefunden.');
        }

        $acceptance = $this->responses->findAcceptanceByOffer($detail->offer->id);
        $termsVersion = $acceptance?->termsVersionId !== null
            ? $this->termsVersions->findById($acceptance->termsVersionId)
            : ($acceptance === null ? $this->termsVersions->latest() : null);

        $orderConfirmation = null;
        if ($acceptance?->orderConfirmationId !== null) {
            $orderConfirmation = $this->orderConfirmations->findById($acceptance->orderConfirmationId);
        }
        if ($orderConfirmation !== null && $orderConfirmation->status === OrderConfirmationStatus::Cancelled) {
            $orderConfirmation = null;
        }

        return new OfferAcceptancePage(
            detail: $detail,
            token: $token->token,
            blockedReason: OfferAcceptanceEligibility::blockedReason($detail->offer),
            termsVersion: $termsVersion,
            acceptance: $acceptance,
            orderConfirmation: $orderConfirmation,
            responses: $this->responses->findByOffer($detail->offer->id),
            companyName: (string) ($this->companySettings->get()->name ?? ''),
        );
    }
}
