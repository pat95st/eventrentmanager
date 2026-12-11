<?php

declare(strict_types=1);

namespace App\Domain\Inquiry;

/** Article requested with an inquiry; the name is kept as a snapshot. */
final class InquiryItem
{
    public function __construct(
        public readonly string $id,
        public readonly string $inquiryId,
        public readonly ?string $articleId,
        public readonly string $articleName,
        public readonly int $quantity,
        public readonly int $sortOrder = 0,
    ) {
    }
}
