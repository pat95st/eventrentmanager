<?php

declare(strict_types=1);

namespace App\Domain\Inquiry;

use DateTimeImmutable;

/**
 * Inquiry of a customer (Migration 206), from the customer portal or from the
 * public inquiry form. Without customer the contact data of the form are
 * kept until staff create an offer; the customer is then assigned or created.
 */
final class Inquiry
{
    public function __construct(
        public readonly string $id,
        public ?string $customerId,
        public readonly InquirySource $source,
        public InquiryStatus $status,
        public readonly ?string $companyName,
        public readonly string $firstName,
        public readonly string $lastName,
        public readonly string $email,
        public readonly ?string $phone,
        public readonly ?string $street,
        public readonly ?string $postalCode,
        public readonly ?string $city,
        public readonly ?string $eventType,
        public readonly ?string $eventLocation,
        public readonly ?DateTimeImmutable $startDate,
        public readonly ?DateTimeImmutable $endDate,
        public readonly ?string $message,
        public ?string $offerId,
        public readonly ?string $ipAddress,
        public readonly DateTimeImmutable $createdAt,
    ) {
    }

    public function contactName(): string
    {
        return trim($this->firstName . ' ' . $this->lastName);
    }

    public function displayName(): string
    {
        $company = trim((string) $this->companyName);

        return $company !== '' ? $company . ' (' . $this->contactName() . ')' : $this->contactName();
    }
}
