<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandInterface;

/** Missing accessories (migration 209): the customer delivered missing pieces later. */
final class RecordAccessoryReturn implements CommandInterface
{
    public function __construct(
        public readonly string $damageId,
        public readonly string $quantity, // as entered
        public readonly ?string $recordedByName = null,
    ) {
    }
}
