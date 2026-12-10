<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

/**
 * Report line of one article (or one free text label): how often and how
 * much was subrented and what it cost. Costs are net; with an actual cost
 * on the subrental it is spread over the positions in proportion to the
 * planned amounts.
 */
final class SubrentalReportRow
{
    public function __construct(
        public readonly ?string $articleId,
        public readonly string $label,
        public readonly ?string $categoryName,
        public int $subrentalCount = 0,
        public int $eventCount = 0,
        public int $quantity = 0,
        public int $pieceDays = 0,
        public float $ownCost = 0.0,
        public float $directCost = 0.0,
        public readonly ?float $purchasePrice = null,
    ) {
    }

    public function totalCost(): float
    {
        return round($this->ownCost + $this->directCost, 2);
    }

    /** Average net cost per piece and day (own and direct billed). */
    public function costPerPieceDay(): ?float
    {
        return $this->pieceDays > 0 ? round($this->totalCost() / $this->pieceDays, 2) : null;
    }

    /** Subrental costs in the period relative to the purchase price of the article (1.0 = purchase price reached). */
    public function purchaseRatio(): ?float
    {
        return $this->purchasePrice !== null && $this->purchasePrice > 0 ? round($this->totalCost() / $this->purchasePrice, 2) : null;
    }

    /** Piece days after which buying one piece would have paid off. */
    public function breakEvenPieceDays(): ?int
    {
        $perDay = $this->costPerPieceDay();

        return $this->purchasePrice !== null && $this->purchasePrice > 0 && $perDay !== null && $perDay > 0
            ? (int) ceil($this->purchasePrice / $perDay)
            : null;
    }
}
