<?php

declare(strict_types=1);

namespace App\Application\Costing;

use App\Application\Subrental\RentalCostLine;
use App\Domain\Costing\ExtraCostCategory;

/** Columns of the contribution margin (migration 203). */
enum CostCategory: string
{
    case Personnel = 'personnel';
    case Travel = 'travel';
    case Subrental = 'subrental';
    case Wear = 'wear';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Personnel => 'Personal',
            self::Travel => 'Fahrt',
            self::Subrental => 'Fremdanmietung',
            self::Wear => 'Abnutzung',
            self::Other => 'Sonstiges',
        };
    }

    public static function forKind(string $kind): self
    {
        return match ($kind) {
            RentalCostLine::KIND_PERSONNEL => self::Personnel,
            RentalCostLine::KIND_TRAVEL => self::Travel,
            RentalCostLine::KIND_SUBRENTAL => self::Subrental,
            RentalCostLine::KIND_WEAR => self::Wear,
            default => self::Other,
        };
    }

    public static function forExtraCost(ExtraCostCategory $category): self
    {
        return match ($category) {
            ExtraCostCategory::Personnel => self::Personnel,
            ExtraCostCategory::Travel => self::Travel,
            ExtraCostCategory::Other => self::Other,
        };
    }
}
