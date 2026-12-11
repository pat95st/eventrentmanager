<?php

declare(strict_types=1);

namespace App\Domain\Offer;

/**
 * Settings of the online offer acceptance (Migration 205, singleton table
 * offer_acceptance_settings): default of Offer::$onlineAcceptanceEnabled for
 * new offers and the address that is notified about customer responses.
 */
final class OfferAcceptanceSettings
{
    public function __construct(
        public bool $defaultOnlineAcceptanceEnabled = true,
        public ?string $notificationEmail = null,
    ) {
    }
}
