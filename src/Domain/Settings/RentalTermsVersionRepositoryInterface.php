<?php

declare(strict_types=1);

namespace App\Domain\Settings;

interface RentalTermsVersionRepositoryInterface
{
    /** Versions are never changed or deleted, only added. */
    public function add(RentalTermsVersion $version): void;

    public function findById(string $id): ?RentalTermsVersion;

    /** Newest version, null if rental terms were never stored. */
    public function latest(): ?RentalTermsVersion;

    /** @return RentalTermsVersion[] newest first */
    public function all(): array;
}
