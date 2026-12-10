<?php

declare(strict_types=1);

namespace App\Application\Settings\Command;

use App\Application\Command\CommandInterface;

final class UpdateDocumentFooterSettings implements CommandInterface
{
    /**
     * @param list<string> $columns one template per column, empty = column not used
     */
    public function __construct(
        public readonly bool $custom,
        public readonly array $columns,
    ) {
    }
}
