<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandInterface;

final class IssueSubrentalMaterial implements CommandInterface
{
    public function __construct(
        public readonly string $rentalId,
        public readonly string $articleId,
        public readonly string $quantity,
        public readonly string $subrentalItemId = '', // '' = assign automatically
    ) {
    }
}
