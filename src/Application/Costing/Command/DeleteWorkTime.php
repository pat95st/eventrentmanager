<?php

declare(strict_types=1);

namespace App\Application\Costing\Command;

use App\Application\Command\CommandInterface;

/** Deletes a work time entry (migration 203). */
final class DeleteWorkTime implements CommandInterface
{
    public function __construct(
        public readonly string $id,
    ) {
    }
}
