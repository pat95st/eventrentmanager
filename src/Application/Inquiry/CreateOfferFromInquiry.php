<?php

declare(strict_types=1);

namespace App\Application\Inquiry;

use App\Application\Command\CommandInterface;

final class CreateOfferFromInquiry implements CommandInterface
{
    public function __construct(public readonly string $inquiryId)
    {
    }
}
