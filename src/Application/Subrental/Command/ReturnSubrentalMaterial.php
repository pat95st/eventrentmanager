<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandInterface;

final class ReturnSubrentalMaterial implements CommandInterface
{
    public function __construct(
        public readonly string $rentalId,
        public readonly string $articleId,
        public readonly string $quantity,
    ) {
    }
}
