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

    /** Missing accessories (migration 209): default deadline for a late delivery in days. */
    public static function accessoryReturnDays(): int
    {
        return self::$settings?->get()->accessoryReturnDays ?? 14;
    }

    /**
     * Missing accessories (migration 209): open accessory damages of a unit,
     * e.g. for the hint at the next issue that the unit is incomplete.
     *
     * @return Damage[]
     */
    public static function openAccessoryDamages(string $inventoryNumberId): array
    {
        return array_values(array_filter(
            self::forInventoryNumber($inventoryNumberId),
            static fn (Damage $d) => $d->isAccessoryDamage() && $d->status->isOpen(),
        ));
    }

    /**
     * Missing accessories (migration 209): provisional damages whose deadline
     * for the late delivery has passed (dashboard tile).
     */
    public static function overdueAccessoryReturns(): int
    {
        return self::$damages?->countSearch(new \App\Domain\Damage\DamageFilter(returnOverdueOn: new \DateTimeImmutable('today'))) ?? 0;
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
