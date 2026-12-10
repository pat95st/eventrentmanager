<?php

declare(strict_types=1);

namespace App\Application\Subrental;

/**
 * One cost line of an event calculation. $kind names the cost type
 * (currently only "subrental"; further types such as technicians or
 * vehicles can be added later without changing the calculation box).
 */
final class RentalCostLine
{
    public const KIND_SUBRENTAL = 'subrental';

    public function __construct(
        public readonly string $kind,
        public readonly string $label,
        public readonly float $amount,
        public readonly bool $planned,
        public readonly ?string $href = null,
    ) {
    }
}
