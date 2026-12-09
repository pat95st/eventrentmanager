<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandInterface;

final class SetArticleReplacementValue implements CommandInterface
{
    public function __construct(
        public readonly string $articleId,
        public readonly ?string $value,
    ) {
    }
}
