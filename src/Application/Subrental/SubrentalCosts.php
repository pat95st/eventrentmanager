<?php

declare(strict_types=1);

namespace App\Application\Subrental;

use App\Domain\Subrental\Subrental;
use App\Domain\Subrental\SubrentalItem;

/** Net costs of a subrental: planned (positions + additional costs) and effective (actual cost from the receipt, if set). */
final class SubrentalCosts
{
    /** @param SubrentalItem[] $items */
    public static function planned(Subrental $subrental, array $items): float
    {
        $sum = (float) $subrental->extraCosts;
        foreach ($items as $item) {
            $sum += $item->lineTotal($subrental->days());
        }

        return round($sum, 2);
    }

    /** @param SubrentalItem[] $items */
    public static function effective(Subrental $subrental, array $items): float
    {
        return $subrental->actualCost !== null ? round((float) $subrental->actualCost, 2) : self::planned($subrental, $items);
    }

    /**
     * Factor that spreads the actual cost over positions and additional
     * costs in proportion to the planned amounts (1.0 without actual cost).
     *
     * @param SubrentalItem[] $items
     */
    public static function actualFactor(Subrental $subrental, array $items): float
    {
        if ($subrental->actualCost === null) {
            return 1.0;
        }
        $planned = self::planned($subrental, $items);

        return $planned > 0 ? (float) $subrental->actualCost / $planned : 1.0;
    }
}
