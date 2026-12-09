<?php

declare(strict_types=1);

namespace App\Domain\Damage;

/**
 * Replacement value per unit of an article (articles.replacement_value,
 * migration 192), kept apart from the Article entity like other optional
 * article extras (dry hire price, input power).
 */
interface ReplacementValueRepositoryInterface
{
    public function forArticle(string $articleId): ?string;

    public function setForArticle(string $articleId, ?string $value): void;
}
