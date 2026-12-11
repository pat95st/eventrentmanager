<?php

declare(strict_types=1);

namespace App\Domain\Depreciation;

use App\Domain\InventoryNumber\RetirementType;
use DateTimeImmutable;

/** Lesemodell: eine Inventarnummer mit allem, was die Abschreibung braucht. */
final class DepreciationAsset
{
    public function __construct(
        public readonly string $inventoryNumberId,
        public readonly string $number,
        public readonly string $articleId,
        public readonly string $articleName,
        public readonly ?string $manufacturerName,
        public readonly ?string $categoryId,
        public readonly ?string $categoryName,
        public readonly ?string $purchasePrice, // eigener Preis der Inventarnummer, sonst der des Artikels
        public readonly ?DateTimeImmutable $acquisitionDate,
        public readonly ?DateTimeImmutable $soldAt,
        // Migration 202: every retirement is a disposal, too (e.g. written off as lost in an inventory count).
        public readonly ?DateTimeImmutable $retiredAt = null,
        public readonly ?RetirementType $retirementType = null,
    ) {
    }

    /** Date the unit left the stock: sale or retirement, whichever came first. */
    public function disposalDate(): ?DateTimeImmutable
    {
        if ($this->soldAt !== null && $this->retiredAt !== null) {
            return min($this->soldAt, $this->retiredAt);
        }

        return $this->soldAt ?? $this->retiredAt;
    }

    /** Kind of disposal for the report: "Verkauf" or the retirement type, null while in stock. */
    public function disposalLabel(): ?string
    {
        $date = $this->disposalDate();
        if ($date === null) {
            return null;
        }
        if ($this->soldAt !== null && $date == $this->soldAt) {
            return 'Verkauf';
        }

        return 'Ausgemustert: ' . ($this->retirementType ?? RetirementType::Sonstiges)->label();
    }

    /** Lässt sich für dieses Exemplar ein Abschreibungsplan berechnen? */
    public function isDepreciable(): bool
    {
        return $this->acquisitionDate !== null && $this->purchasePrice !== null && (float) $this->purchasePrice > 0;
    }

    public function label(): string
    {
        return trim(($this->manufacturerName ?? '') . ' ' . $this->articleName);
    }
}
