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
        // Routine maintenance (migration 208): hour counter readings, counter id
        // => ['value' => raw reading, 'reset' => counter was reset/replaced].
        public readonly array $counterReadings = [],
        // A reading with more hours than possible since the issue is only accepted when confirmed.
        public readonly bool $confirmImplausibleReadings = false,
        // Missing accessories (migration 209): accessory id => ['returned' => pieces,
        // 'unit_value' => replacement value per piece overriding the article's].
        // Lines that are not given count as complete.
        public readonly array $accessoryReturns = [],
        // true = the damages are provisional, the customer may still bring the pieces
        public readonly bool $accessoryProvisional = true,
        public readonly bool $accessoryBlockUnit = false,
        public readonly ?string $accessoryRmaKind = null, // 'extern' | 'eigenreparatur' | null = no RMA
    ) {
    }
}
