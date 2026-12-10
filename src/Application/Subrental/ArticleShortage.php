<?php

declare(strict_types=1);

namespace App\Application\Subrental;

/**
 * Coverage of one planned article of an event over its occupied period:
 * own active inventory numbers plus foreign (subrented) quantity minus what
 * other events reserve on the tightest day.
 */
final class ArticleShortage
{
    public function __construct(
        public readonly string $articleId,
        public readonly string $articleName,
        public readonly int $planned,
        public readonly int $own,
        public readonly int $foreign,
        public readonly int $reservedByOthers,
        public readonly int $available,
    ) {
    }

    public function shortage(): int
    {
        return max(0, $this->planned - $this->available);
    }

    public function isShort(): bool
    {
        return $this->shortage() > 0;
    }
}
