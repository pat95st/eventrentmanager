<?php

declare(strict_types=1);

namespace App\Domain\RoutineMaintenance;

/** Named operating hours counter of an article, e.g. "Lampe" or "Gerät". */
final class HourCounter
{
    public function __construct(
        public readonly string $id,
        public readonly string $articleId,
        public string $name,
        public bool $requiredOnReturn,
        public int $sortOrder,
    ) {
    }
}
