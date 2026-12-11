<?php

declare(strict_types=1);

namespace App\Application\Inquiry;

use App\Application\Command\CommandInterface;
use App\Domain\Inquiry\InquiryStatus;

final class ChangeInquiryStatus implements CommandInterface
{
    public function __construct(public readonly string $inquiryId, public readonly InquiryStatus $status)
    {
    }
}
