<?php

declare(strict_types=1);

namespace App\Application\Inquiry;

use App\Application\Command\CommandInterface;

/** Assigns an existing customer, or creates one from the inquiry's contact data ($customerId null). */
final class AssignInquiryCustomer implements CommandInterface
{
    public function __construct(public readonly string $inquiryId, public readonly ?string $customerId)
    {
    }
}
