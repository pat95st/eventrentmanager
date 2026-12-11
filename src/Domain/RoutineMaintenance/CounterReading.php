<?php

declare(strict_types=1);

namespace App\Domain\RoutineMaintenance;

use DateTimeImmutable;

/**
 * A recorded reading of an hour counter of a unit. isReset marks a counter
 * that was reset or replaced: the reading starts a new segment and may be
 * lower than the previous one.
 */
final class CounterReading
{
    public function __construct(
        public readonly string $id,
        public readonly string $inventoryNumberId,
        public readonly string $counterId,
        public readonly float $value,
        public readonly bool $isReset,
        public readonly ReadingSource $source,
        public readonly ?string $rentalId,
        public readonly ?string $issuedItemId,
        public readonly ?string $rmaId,
        public readonly ?string $userId,
        public readonly ?string $userName,
        public readonly ?string $note,
        public readonly DateTimeImmutable $recordedAt,
    ) {
    }
}
