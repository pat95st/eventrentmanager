<?php

declare(strict_types=1);

namespace App\Application\Rental\Command;

use App\Application\Command\CommandInterface;

/** Rückgabe-Checkliste: erfasst die Rückgabe eines ausgegebenen Postens inkl. Funktionstest-Ergebnis. */
final class ReturnRentalItem implements CommandInterface
{
    public function __construct(
        public readonly string $issuedItemId,
        public readonly bool $functionTestPassed,
        // Damages (migration 192): a failed function test reports a damage of
        // the unit. Description, block and RMA are optional details of it.
        public readonly ?string $damageDescription = null,
        public readonly ?bool $blockUnit = null,
        public readonly ?string $rmaKind = null, // 'extern' | 'eigenreparatur' | null = no RMA
        public readonly ?string $reportedByUserId = null,
        public readonly ?string $reportedByName = null,
    ) {
    }
}
