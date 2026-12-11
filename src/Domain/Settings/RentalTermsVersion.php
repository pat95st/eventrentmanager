<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use DateTimeImmutable;

/**
 * Immutable version of the rental terms (Migration 205). Every change of
 * LegalSettings::$rentalTermsMarkdown creates a new version (see
 * UpdateLegalSettingsHandler); online offer acceptances and the signature at
 * issue reference the version the customer agreed to.
 */
final class RentalTermsVersion
{
    public function __construct(
        public readonly string $id,
        public readonly int $versionNumber,
        public readonly string $termsMarkdown,
        public readonly DateTimeImmutable $createdAt,
    ) {
    }
}
