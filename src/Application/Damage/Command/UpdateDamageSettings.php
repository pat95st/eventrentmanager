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
    ) {
    }
}
