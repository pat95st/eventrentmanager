<?php

declare(strict_types=1);

namespace App\Domain\Offer;

/**
 * Settings of the online offer acceptance (Migration 205, singleton table
 * offer_acceptance_settings): default of Offer::$onlineAcceptanceEnabled for
 * new offers, the address that is notified about customer responses and the
 * acceptance QR code in offer PDFs.
 */
final class OfferAcceptanceSettings
{
    public function __construct(
        public bool $defaultOnlineAcceptanceEnabled = true,
        public ?string $notificationEmail = null,
        // Print a QR code with the acceptance link into the offer PDF.
        public bool $pdfQrCodeEnabled = true,
    ) {
    }
}
