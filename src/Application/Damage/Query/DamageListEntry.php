<?php

declare(strict_types=1);

namespace App\Application\Damage\Query;

use App\Domain\Damage\Damage;

/** One row of the damage list with resolved display names. */
final class DamageListEntry
{
    public function __construct(
        public readonly Damage $damage,
        public readonly ?string $articleLabel,
        public readonly ?string $inventoryNumber,
        public readonly ?string $customerName,
        public readonly ?string $rentalName,
    ) {
    }
}
