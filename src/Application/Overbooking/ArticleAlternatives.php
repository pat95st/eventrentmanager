<?php

declare(strict_types=1);

namespace App\Application\Overbooking;

use App\Domain\Article\ArticleBundleComponentRepositoryInterface;

/**
 * Replacement articles for an article (overbooking overview): every article
 * that is entered as an alternative (migration 111) to a bundle component
 * consisting of the article. Only in this direction, main article to
 * alternative, never back. Applies to the article wherever it is planned,
 * also when it was booked on its own.
 */
final class ArticleAlternatives
{
    /** @var array<string, list<string>> */
    private array $cache = [];

    public function __construct(private readonly ArticleBundleComponentRepositoryInterface $components)
    {
    }

    /** @return list<string> alternative article ids in the order of the bundles' alternative lists */
    public function for(string $articleId): array
    {
        if (isset($this->cache[$articleId])) {
            return $this->cache[$articleId];
        }
        $result = [];
        $bundleIds = $this->components->findBundleIdsContaining($articleId);
        foreach ($bundleIds === [] ? [] : $this->components->findByBundles($bundleIds) as $components) {
            foreach ($components as $component) {
                if ($component->componentArticleId !== $articleId) {
                    continue;
                }
                foreach ($component->alternativeArticleIds as $alternativeId) {
                    if ($alternativeId !== $articleId && !in_array($alternativeId, $result, true)) {
                        $result[] = $alternativeId;
                    }
                }
            }
        }

        return $this->cache[$articleId] = $result;
    }

    public function isAlternative(string $articleId, string $alternativeId): bool
    {
        return in_array($alternativeId, $this->for($articleId), true);
    }
}
