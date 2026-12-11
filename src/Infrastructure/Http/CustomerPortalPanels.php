<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\CustomerPortal\CustomerPortalAccessRepositoryInterface;
use App\Domain\CustomerPortal\CustomerPortalCatalogRepositoryInterface;
use App\Domain\CustomerPortal\CustomerPortalSettingsRepositoryInterface;

/**
 * State for the customer portal panels on the article page (catalog flag)
 * and the customer form (access block), Migration 206. Configured once in
 * bootstrap like LegalFooterLinks, so the existing controllers stay as they
 * are.
 */
final class CustomerPortalPanels
{
    private static ?CustomerPortalSettingsRepositoryInterface $settings = null;
    private static ?CustomerPortalAccessRepositoryInterface $access = null;
    private static ?CustomerPortalCatalogRepositoryInterface $catalog = null;

    public static function configure(
        CustomerPortalSettingsRepositoryInterface $settings,
        CustomerPortalAccessRepositoryInterface $access,
        CustomerPortalCatalogRepositoryInterface $catalog,
    ): void {
        self::$settings = $settings;
        self::$access = $access;
        self::$catalog = $catalog;
    }

    public static function available(): bool
    {
        return self::$settings !== null;
    }

    public static function portalEnabled(): bool
    {
        return self::$settings?->get()->enabled ?? false;
    }

    public static function customerBlocked(string $customerId): bool
    {
        return self::$access?->isBlocked($customerId) ?? false;
    }

    public static function articleListed(string $articleId): bool
    {
        return self::$catalog?->isListed($articleId) ?? false;
    }
}
