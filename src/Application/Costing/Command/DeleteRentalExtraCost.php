<?php

declare(strict_types=1);

namespace App\Application\Costing\Command;

use App\Application\Command\CommandInterface;

/** Deletes a manually entered cost of an event (migration 203). */
final class DeleteRentalExtraCost implements CommandInterface
{
    public function __construct(
        public readonly string $id,
    ) {
    }
}
