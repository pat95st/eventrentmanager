<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Article\Article;
use App\Domain\Article\ArticleImage;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Audit\AuditEntityType;
use PDO;

/**
 * Audit log decorator for articles (master data and prices; images are not recorded).
 * Reads are delegated unchanged.
 */
final class AuditingArticleRepository implements ArticleRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly ArticleRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::ARTICLE,
            'articles',
            labelColumns: ['name'],
        );
    }

    public function save(Article $article): void
    {
        $this->table->save($article->id, fn () => $this->inner->save($article));
    }

    public function findById(string $id): ?Article
    {
        return $this->inner->findById($id);
    }

    /**
     * @param string[] $manufacturerIds zusätzlicher Mehrfachfilter (ODER-verknüpft), siehe ListArticles::$manufacturerIds
     */
    public function search(?string $searchTerm, ?string $manufacturerId, array $categoryIds, int $limit, int $offset, bool $onlyActive = false, array $manufacturerIds = [], bool $onlyRentableIndividually = false, bool $excludeBundles = false): array
    {
        return $this->inner->search($searchTerm, $manufacturerId, $categoryIds, $limit, $offset, $onlyActive, $manufacturerIds, $onlyRentableIndividually, $excludeBundles);
    }

    /**
     * @param string[] $manufacturerIds siehe search()
     */
    public function countSearch(?string $searchTerm, ?string $manufacturerId, array $categoryIds, bool $onlyActive = false, array $manufacturerIds = [], bool $onlyRentableIndividually = false, bool $excludeBundles = false): int
    {
        return $this->inner->countSearch($searchTerm, $manufacturerId, $categoryIds, $onlyActive, $manufacturerIds, $onlyRentableIndividually, $excludeBundles);
    }

    public function countByCategory(string $categoryId): int
    {
        return $this->inner->countByCategory($categoryId);
    }

    public function countByManufacturer(string $manufacturerId): int
    {
        return $this->inner->countByManufacturer($manufacturerId);
    }

    public function existsByPrefix(string $manufacturerId, string $prefix, ?string $excludeId = null): bool
    {
        return $this->inner->existsByPrefix($manufacturerId, $prefix, $excludeId);
    }

    public function delete(string $id): void
    {
        $this->table->delete($id, fn () => $this->inner->delete($id));
    }

    public function addImage(ArticleImage $image): void
    {
        $this->inner->addImage($image);
    }

    public function deleteImage(string $imageId): ?ArticleImage
    {
        return $this->inner->deleteImage($imageId);
    }

    public function findImageById(string $imageId): ?ArticleImage
    {
        return $this->inner->findImageById($imageId);
    }
}
