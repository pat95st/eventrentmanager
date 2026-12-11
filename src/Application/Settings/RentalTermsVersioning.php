<?php

declare(strict_types=1);

namespace App\Application\Settings;

use App\Domain\Settings\RentalTermsVersion;
use App\Domain\Settings\RentalTermsVersionRepositoryInterface;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Keeps the immutable versions of the rental terms (Migration 205): a new
 * version is only created when the text actually changed. Empty terms create
 * no version; the latest version then stays the last one that was stored.
 */
final class RentalTermsVersioning
{
    public function __construct(private readonly RentalTermsVersionRepositoryInterface $versions)
    {
    }

    /** Records $termsMarkdown as a new version if it differs from the latest one. */
    public function record(?string $termsMarkdown): ?RentalTermsVersion
    {
        if ($termsMarkdown === null || trim($termsMarkdown) === '') {
            return null;
        }

        $latest = $this->versions->latest();
        if ($latest !== null && $latest->termsMarkdown === $termsMarkdown) {
            return $latest;
        }

        $version = new RentalTermsVersion(
            id: Uuid::v4(),
            versionNumber: ($latest?->versionNumber ?? 0) + 1,
            termsMarkdown: $termsMarkdown,
            createdAt: new DateTimeImmutable(),
        );
        $this->versions->add($version);

        return $version;
    }
}
