<?php

declare(strict_types=1);

namespace App\Domain\Offer;

interface OfferCustomerResponseRepositoryInterface
{
    public function add(OfferCustomerResponse $response): void;

    /** @return OfferCustomerResponse[] newest first */
    public function findByOffer(string $offerId): array;

    public function findAcceptanceByOffer(string $offerId): ?OfferCustomerResponse;
}
