<?php

declare(strict_types=1);

namespace App\Application\Federation\Command;

use App\Application\Command\CommandInterface;

/**
 * Links the articles of an outgoing material request to our own articles
 * (migration 201); accepted requests then count towards our stock.
 */
final class LinkPartnerRequestItems implements CommandInterface
{
    public function __construct(
        public readonly string $requestId,
        /** @var array<string, string> partner article id => own article id ('' = no link) */
        public readonly array $links,
    ) {
    }
}
