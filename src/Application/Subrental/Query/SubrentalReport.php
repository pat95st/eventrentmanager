<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use DateTimeImmutable;

/** Report "frequently subrented articles" for a period. */
final class SubrentalReport
{
    /**
     * @param SubrentalReportRow[] $articleRows
     * @param SubrentalReportRow[] $freeTextRows
     */
    public function __construct(
        public readonly DateTimeImmutable $from,
        public readonly DateTimeImmutable $until,
        public readonly array $articleRows,
        public readonly array $freeTextRows,
        public readonly int $subrentalCount,
        public readonly float $extraCostsOwn,
        public readonly float $extraCostsDirect,
    ) {
    }

    public function totalOwnCost(): float
    {
        $sum = $this->extraCostsOwn;
        foreach ([...$this->articleRows, ...$this->freeTextRows] as $row) {
            $sum += $row->ownCost;
        }

        return round($sum, 2);
    }

    public function totalDirectCost(): float
    {
        $sum = $this->extraCostsDirect;
        foreach ([...$this->articleRows, ...$this->freeTextRows] as $row) {
            $sum += $row->directCost;
        }

        return round($sum, 2);
    }
}
