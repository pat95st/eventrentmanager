<?php

declare(strict_types=1);

namespace App\Application\Costing\Query;

use App\Application\Query\QueryInterface;
use DateTimeImmutable;

/**
 * Article profitability report (Berichte › Artikel-Rentabilität). Without a
 * period the default number of months of the settings, ending today; with
 * $articleId only that article (box on the article page).
 */
final class GetArticleProfitability implements QueryInterface
{
    public function __construct(
        public readonly ?DateTimeImmutable $from = null,
        public readonly ?DateTimeImmutable $to = null,
        public readonly ?string $articleId = null,
    ) {
    }
}
