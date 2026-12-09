<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Damage\ReplacementValueRepositoryInterface;
use PDO;

final class MariadbReplacementValueRepository implements ReplacementValueRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function forArticle(string $articleId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT replacement_value FROM articles WHERE id = :id');
        $stmt->execute(['id' => $articleId]);
        $value = $stmt->fetchColumn();

        return $value !== false && $value !== null ? (string) $value : null;
    }

    public function setForArticle(string $articleId, ?string $value): void
    {
        $stmt = $this->pdo->prepare('UPDATE articles SET replacement_value = :value WHERE id = :id');
        $stmt->execute(['value' => $value, 'id' => $articleId]);
    }
}
