<?php

declare(strict_types=1);

namespace App\Application\Inquiry;

use App\Application\Command\CommandInterface;
use App\Domain\Inquiry\InquirySource;

final class SubmitInquiry implements CommandInterface
{
    /** @param array<string, string> $items article id => quantity (raw form input) */
    public function __construct(
        public readonly InquirySource $source,
        public readonly ?string $customerId,
        public readonly string $companyName,
        public readonly string $firstName,
        public readonly string $lastName,
        public readonly string $email,
        public readonly string $phone,
        public readonly string $street,
        public readonly string $postalCode,
        public readonly string $city,
        public readonly string $eventType,
        public readonly string $eventLocation,
        public readonly string $startDate,
        public readonly string $endDate,
        public readonly string $message,
        public readonly array $items,
        public readonly bool $privacyAccepted,
        public readonly ?string $ipAddress,
    ) {
    }
}
