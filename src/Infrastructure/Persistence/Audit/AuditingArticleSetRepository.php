<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Application\Audit\AuditReferenceResolverInterface;
use App\Domain\ArticleSet\ArticleSet;
use App\Domain\ArticleSet\ArticleSetRepositoryInterface;
use App\Domain\ArticleSet\ArticleSetUpgrade;
use App\Domain\Audit\AuditEntityType;
use PDO;

/**
 * Audit log decorator for article sets, their items, rules and upgrades.
 * Reads are delegated unchanged.
 */
final class AuditingArticleSetRepository implements ArticleSetRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly ArticleSetRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::ARTICLE_SET,
            'article_sets',
            ['article_id' => AuditReferenceResolverInterface::ARTICLE],
            labelColumns: ['name'],
            children: [
                'items' => ['table' => 'article_set_items', 'fk' => 'set_id', 'order' => 'sort_order, id', 'ignore' => ['id']],
                'rules' => ['table' => 'article_set_rules', 'fk' => 'set_id', 'order' => 'sort_order, id', 'ignore' => ['id']],
                'upgrades' => ['table' => 'article_set_upgrades', 'fk' => 'set_id', 'order' => 'sort_order, id', 'ignore' => ['id']],
            ],
        );
    }

    public function save(ArticleSet $set): void
    {
        $this->table->save($set->id, fn () => $this->inner->save($set));
    }

    public function findById(string $id): ?ArticleSet
    {
        return $this->inner->findById($id);
    }

    /**
     * @return ArticleSet[] nach Name sortiert
     */
    public function findAll(bool $onlyActive = false): array
    {
        return $this->inner->findAll($onlyActive);
    }

    public function delete(string $id): void
    {
        $this->table->delete($id, fn () => $this->inner->delete($id));
    }

    /**
     * @return ArticleSetItem[]
     */
    public function findItems(string $setId): array
    {
        return $this->inner->findItems($setId);
    }

    /**
     * @param ArticleSetItem[] $items
     */
    public function replaceItems(string $setId, array $items): void
    {
        $this->table->saveChildren('items', $setId, fn () => $this->inner->replaceItems($setId, $items));
    }

    /**
     * @return ArticleSetRule[]
     */
    public function findRules(string $setId): array
    {
        return $this->inner->findRules($setId);
    }

    /**
     * @param ArticleSetRule[] $rules
     */
    public function replaceRules(string $setId, array $rules): void
    {
        $this->table->saveChildren('rules', $setId, fn () => $this->inner->replaceRules($setId, $rules));
    }

    /**
     * @return ArticleSetUpgrade[] inkl. Artikel
     */
    public function findUpgrades(string $setId): array
    {
        return $this->inner->findUpgrades($setId);
    }

    /**
     * @param ArticleSetUpgrade[] $upgrades inkl. Artikel
     */
    public function replaceUpgrades(string $setId, array $upgrades): void
    {
        $this->table->saveChildren('upgrades', $setId, fn () => $this->inner->replaceUpgrades($setId, $upgrades));
    }

    public function findUpgradeById(string $upgradeId): ?ArticleSetUpgrade
    {
        return $this->inner->findUpgradeById($upgradeId);
    }

    public function isArticleUsed(string $articleId): bool
    {
        return $this->inner->isArticleUsed($articleId);
    }
}
