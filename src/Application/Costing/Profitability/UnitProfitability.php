<?php

declare(strict_types=1);

namespace App\Application\Costing\Profitability;

/** Profitability of one inventory number (unit). */
final class UnitProfitability
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_RETIRED = 'retired';
    public const STATUS_SOLD = 'sold';

    public function __construct(
        public readonly string $id,
        public readonly string $number,
        public readonly ?float $purchasePrice,
        public readonly string $status,
        public readonly ?string $statusDate,
        public readonly float $revenue,
        public readonly float $revenueLast12Months,
        public readonly float $saleProceeds,
        public readonly float $repairCosts,
        public readonly int $availableDays,
        public readonly int $rentedDays,
        public readonly int $rmaDays,
        public readonly int $rentals,
        public readonly ?string $lastRentalOn,
    ) {
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_RETIRED => 'ausgemustert',
            self::STATUS_SOLD => 'verkauft',
            default => 'aktiv',
        };
    }

    public function utilisation(): ?float
    {
        return $this->availableDays > 0 ? min(1.0, $this->rentedDays / $this->availableDays) : null;
    }

    public function amortisation(): Amortisation
    {
        return new Amortisation(
            $this->revenue + $this->saleProceeds,
            $this->purchasePrice !== null ? $this->purchasePrice + $this->repairCosts : null,
            $this->revenueLast12Months,
            $this->isActive(),
        );
    }
}
