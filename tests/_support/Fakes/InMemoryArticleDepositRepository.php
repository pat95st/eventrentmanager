<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\Deposit\ArticleDepositRepositoryInterface;
use App\Domain\Deposit\Deposit;
use App\Domain\Deposit\DepositRepositoryInterface;

final class InMemoryArticleDepositRepository implements ArticleDepositRepositoryInterface
{
    /** @var array<string, string> */
    public array $amounts = [];

    public function forArticle(string $articleId): ?string
    {
        return $this->amounts[$articleId] ?? null;
    }

    public function forArticles(array $articleIds): array
    {
        return array_intersect_key($this->amounts, array_flip($articleIds));
    }

    public function setForArticle(string $articleId, ?string $amount): void
    {
        if ($amount === null) {
            unset($this->amounts[$articleId]);
        } else {
            $this->amounts[$articleId] = $amount;
        }
    }
}
