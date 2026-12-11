<?php

declare(strict_types=1);

namespace App\Application\Article\Command;

use App\Application\Command\CommandInterface;

final class UpdateArticleAccessory implements CommandInterface
{
    public function __construct(
        public readonly string $id,
        public readonly string $quantity,
        public readonly string $description,
        // Replacement value per piece (migration 209), German notation, empty = none.
        public readonly ?string $replacementValue = null,
    ) {
    }
}
