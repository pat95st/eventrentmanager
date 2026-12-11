<?php

declare(strict_types=1);

namespace App\Domain\Offer;

interface OfferAcceptanceTokenRepositoryInterface
{
    /** Upsert per offer: a new token replaces the existing one. */
    public function save(OfferAcceptanceToken $token): void;

    public function findByOfferId(string $offerId): ?OfferAcceptanceToken;

    public function findByToken(string $token): ?OfferAcceptanceToken;
}
