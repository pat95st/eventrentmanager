<?php

declare(strict_types=1);

namespace App\Domain\RoutineMaintenance;

/**
 * Unit specific setting: the unit has no readable hour counter, so hours
 * based rules use the fallback trigger (rentals and/or months) instead.
 */
final class UnitMaintenanceSettings
{
    public function __construct(
        public readonly string $inventoryNumberId,
        public bool $noHourMeter,
        public ?int $fallbackRentals,
        public ?int $fallbackMonths,
    ) {
    }

    public static function none(string $inventoryNumberId): self
    {
        return new self($inventoryNumberId, false, null, null);
    }
}
