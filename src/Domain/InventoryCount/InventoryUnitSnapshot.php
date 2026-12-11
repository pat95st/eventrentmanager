<?php

declare(strict_types=1);

namespace App\Domain\InventoryCount;

use DateTimeImmutable;

/** Read model: the state of one unit as the reconciliation needs it. */
final class InventoryUnitSnapshot
{
    public const ABSENT_ISSUED = 'vermietet';
    public const ABSENT_REPAIR = 'reparatur';
    public const ABSENT_SOLD = 'verkauft';

    public function __construct(
        public readonly string $id,
        public readonly string $number,
        public readonly string $articleId,
        public readonly string $articleLabel,
        public readonly ?string $warehouseId,
        public readonly ?string $warehouseName,
        public readonly bool $retired,
        public readonly bool $sold,
        public readonly bool $issued,
        public readonly bool $inRepair,
        // Derived "last seen": latest inventory scan, issue, return or return
        // from repair; falls back to the creation of the unit.
        public readonly ?DateTimeImmutable $lastSeenAt,
        public readonly ?string $lastSeenSource = null, // see InventoryCountReadModelInterface::SOURCE_*
    ) {
    }

    /** Why the unit is legitimately not in the warehouse, or null. */
    public function absenceReason(): ?string
    {
        return match (true) {
            $this->sold => self::ABSENT_SOLD,
            $this->issued => self::ABSENT_ISSUED,
            $this->inRepair => self::ABSENT_REPAIR,
            default => null,
        };
    }

    public static function absenceLabel(?string $reason): string
    {
        return match ($reason) {
            self::ABSENT_ISSUED => 'ausgegeben (Veranstaltung)',
            self::ABSENT_REPAIR => 'in Reparatur (RMA)',
            self::ABSENT_SOLD => 'verkauft',
            default => '',
        };
    }
}
