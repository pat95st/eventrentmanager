<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal;

/**
 * Settings of the customer portal (Migration 206, singleton table
 * customer_portal_settings). The portal is off by default so that nothing
 * becomes public with the update.
 */
final class CustomerPortalSettings
{
    public function __construct(
        public bool $enabled = false,
        // Public inquiry form (/anfrage) for new customers, only while the portal is enabled.
        public bool $publicInquiryEnabled = true,
    ) {
    }

    public function publicInquiryAvailable(): bool
    {
        return $this->enabled && $this->publicInquiryEnabled;
    }
}
