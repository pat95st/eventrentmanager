<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Application\Query\QueryInterface;

/** Online acceptance panel on the internal offer page (Migration 205). */
final class GetOfferOnlineAcceptanceStatus implements QueryInterface
{
    public function __construct(public readonly string $offerId)
    {
    }
}
