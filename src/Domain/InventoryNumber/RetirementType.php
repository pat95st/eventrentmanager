<?php

declare(strict_types=1);

namespace App\Domain\InventoryNumber;

/**
 * Kind of disposal when a unit is retired (migration 201). Every retirement
 * counts as a disposal in the depreciation (AfA); the type is shown in the
 * depreciation report and the inventory count log.
 */
enum RetirementType: string
{
    case Verloren = 'verloren';
    case Verschrottet = 'verschrottet';
    case Sonstiges = 'sonstiges';

    public function label(): string
    {
        return match ($this) {
            self::Verloren => 'Verloren',
            self::Verschrottet => 'Defekt/verschrottet',
            self::Sonstiges => 'Sonstiges',
        };
    }

    /** @return RetirementType[] */
    public static function all(): array
    {
        return [self::Verloren, self::Verschrottet, self::Sonstiges];
    }
}
