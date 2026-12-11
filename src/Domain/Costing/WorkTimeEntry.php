<?php

declare(strict_types=1);

namespace App\Domain\Costing;

use DateTimeImmutable;

/**
 * Time actually worked by a technician at an event (migration 203). $rate is
 * the internal cost per unit at the time of saving (snapshot); null means no
 * rate was known then, the current rate is used instead.
 */
final class WorkTimeEntry
{
    public const MAX_HOURS = 999.0;
    public const MAX_DAYS = 366.0;

    public function __construct(
        public readonly string $id,
        public readonly string $rentalId,
        public readonly string $userId,
        public readonly ?DateTimeImmutable $workDate,
        public readonly WorkTimeUnit $unit,
        public readonly string $quantity,
        public readonly ?string $rate,
        public readonly ?string $note,
        public readonly ?string $createdByUserId,
        public readonly DateTimeImmutable $createdAt,
    ) {
    }
}
