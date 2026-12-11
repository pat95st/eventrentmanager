<?php

declare(strict_types=1);

namespace App\Application\Costing\Command;

use App\Application\Command\CommandInterface;

/** Records time a technician worked at an event (migration 203). */
final class RecordWorkTime implements CommandInterface
{
    public function __construct(
        public readonly string $rentalId,
        public readonly string $userId,
        public readonly string $workDate,
        public readonly string $unit,
        public readonly string $quantity,
        public readonly string $note,
        public readonly ?string $actingUserId = null,
    ) {
    }
}
