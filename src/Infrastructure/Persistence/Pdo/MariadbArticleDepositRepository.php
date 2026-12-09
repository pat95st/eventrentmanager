<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Deposit\ArticleDepositRepositoryInterface;
use PDO;

final class MariadbArticleDepositRepository implements ArticleDepositRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function forArticle(string $articleId): ?string
    {
        return $this->forArticles([$articleId])[$articleId] ?? null;
    }

    public function forArticles(array $articleIds): array
    {
        $articleIds = array_values(array_unique($articleIds));
        if ($articleIds === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($articleIds), '?'));
        $stmt = $this->pdo->prepare("SELECT id, deposit_amount FROM articles WHERE deposit_amount IS NOT NULL AND id IN ($placeholders)");
        $stmt->execute($articleIds);
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[(string) $row['id']] = (string) $row['deposit_amount'];
        }

        return $result;
    }

    public function setForArticle(string $articleId, ?string $amount): void
    {
        $this->pdo->prepare('UPDATE articles SET deposit_amount = :amount WHERE id = :id')->execute(['amount' => $amount, 'id' => $articleId]);
    }
}
