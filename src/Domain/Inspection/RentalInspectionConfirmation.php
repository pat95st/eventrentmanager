<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

use DateTimeImmutable;

/** A confirmed inspection warning at issue (logged per rental, unit and type). */
final class RentalInspectionConfirmation
{
    public function __construct(
        public readonly string $id,
        public readonly string $rentalId,
        public readonly string $inventoryNumberId,
        public readonly string $inspectionTypeId,
        public readonly string $issue, // see UnitInspectionIssue
        public readonly ?string $confirmedByUserId,
        public readonly DateTimeImmutable $confirmedAt,
    ) {
    }
}
