<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

/** External inspection service provider (e.g. a TÜV office or electrician). */
final class InspectionProvider
{
    /** @param string[] $inspectionTypeIds types the provider covers */
    public function __construct(
        public readonly string $id,
        public string $name,
        public ?string $contactPerson,
        public ?string $street,
        public ?string $postalCode,
        public ?string $city,
        public ?string $phone,
        public ?string $email,
        public ?string $notes,
        public bool $isActive,
        public array $inspectionTypeIds,
    ) {
    }

    public function addressLine(): string
    {
        $city = trim(($this->postalCode ?? '') . ' ' . ($this->city ?? ''));

        return implode(', ', array_filter([$this->street, $city], static fn ($p) => $p !== null && $p !== ''));
    }
}
