<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandInterface;

final class MarkSubrentalReceived implements CommandInterface
{
    public function __construct(
        public readonly string $id,
    ) {
    }
}
