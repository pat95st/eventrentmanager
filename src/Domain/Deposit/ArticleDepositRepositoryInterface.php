<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

/** articles.deposit_amount: deposit per piece (migration 194). */
interface ArticleDepositRepositoryInterface
{
    public function forArticle(string $articleId): ?string;

    /**
     * @param list<string> $articleIds
     * @return array<string, string> article id => amount (only articles with a deposit)
     */
    public function forArticles(array $articleIds): array;

    public function setForArticle(string $articleId, ?string $amount): void;
}
