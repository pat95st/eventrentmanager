<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Application\Command\CommandInterface;

/** Switches the online acceptance of one offer on or off (Migration 205). */
final class SetOfferOnlineAcceptance implements CommandInterface
{
    public function __construct(
        public readonly string $offerId,
        public readonly bool $enabled,
    ) {
    }
}
