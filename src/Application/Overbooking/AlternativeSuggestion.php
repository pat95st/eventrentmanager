<?php

declare(strict_types=1);

namespace App\Application\Overbooking;

/** An alternative article that is free in the event period (overbooking overview). */
final class AlternativeSuggestion
{
    public function __construct(
        public readonly string $articleId,
        public readonly string $articleName,
        /** Free on every day of the occupied period of the event. */
        public readonly int $free,
        /** Pieces to move: min(free, shortage, still movable quantity). */
        public readonly int $suggestedQuantity,
    ) {
    }
}
