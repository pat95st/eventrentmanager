<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Application\Query\QueryInterface;

/** Public offer page behind the token link (Migration 205). */
final class GetOfferAcceptancePage implements QueryInterface
{
    public function __construct(public readonly string $token)
    {
    }
}
