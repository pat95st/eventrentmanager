<?php

declare(strict_types=1);

namespace App\Application\Subrental;

use App\Application\Costing\CostCategory;

/**
 * One cost line of an event calculation. $kind names the cost type
 * (subrental, personnel, travel, wear, damage, goods or extra); $category
 * decides the column of the contribution margin (derived from the kind if
 * not given). $hint is a short note shown next to the line, e.g. that a
 * default rate was used.
 */
final class RentalCostLine
{
    public const KIND_SUBRENTAL = 'subrental';
    public const KIND_PERSONNEL = 'personnel';
    public const KIND_TRAVEL = 'travel';
    public const KIND_WEAR = 'wear';
    public const KIND_DAMAGE = 'damage';
    public const KIND_GOODS = 'goods';
    public const KIND_EXTRA = 'extra';

    public function __construct(
        public readonly string $kind,
        public readonly string $label,
        public readonly float $amount,
        public readonly bool $planned,
        public readonly ?string $href = null,
        public readonly ?CostCategory $category = null,
        public readonly ?string $hint = null,
    ) {
    }

    public function category(): CostCategory
    {
        return $this->category ?? CostCategory::forKind($this->kind);
    }
}
