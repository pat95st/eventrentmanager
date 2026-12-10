<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandInterface;

final class CreateSubrental implements CommandInterface
{
    public function __construct(
        public readonly SubrentalInput $input,
    ) {
    }
}
