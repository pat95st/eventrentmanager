<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal;

/**
 * Articles offered in the portal catalog (Migration 206): only articles with
 * the "im Kundenportal anzeigen" flag that are active, rentable individually
 * and billable.
 */
interface CustomerPortalCatalogRepositoryInterface
{
    public function isListed(string $articleId): bool;

    public function setListed(string $articleId, bool $listed): void;

    /**
     * Visible catalog entries, sorted by category and name.
     *
     * @return list<array{id: string, name: string, shortText: ?string, category: ?string, dailyPrice: ?string, imagePath: ?string}>
     */
    public function visibleEntries(): array;

    /**
     * All flagged articles incl. those not visible (inactive etc.), for the settings page.
     *
     * @return list<array{id: string, name: string, visible: bool}>
     */
    public function listedArticles(): array;
}
