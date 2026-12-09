<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Damage\DamageIssueGate;
use App\Domain\Damage\Damage;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Damage\DamageSettingsRepositoryInterface;
use App\Domain\Damage\ReplacementValueRepositoryInterface;

/**
 * Access of existing views (unit page, event page, article form) to damages
 * and replacement values (migration 192), like CurrentValueLookup; set in
 * bootstrap.php. Without repositories everything is empty.
 */
final class DamageLookup
{
    private static ?DamageRepositoryInterface $damages = null;
    private static ?DamageIssueGate $gate = null;
    private static ?ReplacementValueRepositoryInterface $replacementValues = null;
    private static ?DamageSettingsRepositoryInterface $settings = null;

    public static function set(
        DamageRepositoryInterface $damages,
        DamageIssueGate $gate,
        ReplacementValueRepositoryInterface $replacementValues,
        DamageSettingsRepositoryInterface $settings,
    ): void {
        self::$damages = $damages;
        self::$gate = $gate;
        self::$replacementValues = $replacementValues;
        self::$settings = $settings;
    }

    /** Default of "block unit" when reporting a damage. */
    public static function blockUnitDefault(): bool
    {
        return self::$settings?->get()->blockUnitDefault ?? true;
    }

    public static function isAvailable(): bool
    {
        return self::$damages !== null;
    }

    /** @return Damage[] */
    public static function forInventoryNumber(string $inventoryNumberId): array
    {
        return self::$damages?->findByInventoryNumber($inventoryNumberId) ?? [];
    }

    /** @return Damage[] */
    public static function forRental(string $rentalId): array
    {
        return self::$damages?->findByRental($rentalId) ?? [];
    }

    /** @return Damage[] open damages that block the unit */
    public static function blockingDamages(string $inventoryNumberId): array
    {
        return self::$gate?->blockingDamages($inventoryNumberId) ?? [];
    }

    public static function replacementValue(?string $articleId): ?string
    {
        return $articleId !== null && $articleId !== '' ? self::$replacementValues?->forArticle($articleId) : null;
    }
}
