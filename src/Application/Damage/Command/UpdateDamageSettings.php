<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandInterface;

final class UpdateDamageSettings implements CommandInterface
{
    public function __construct(
        public readonly bool $invoiceTaxable,
        public readonly ?string $notTaxableNote,
        public readonly bool $blockUnitDefault,
        // Missing accessories (migration 209): default deadline for a late delivery in days, as entered
        public readonly ?string $accessoryReturnDays = null,
    ) {
    }
}
