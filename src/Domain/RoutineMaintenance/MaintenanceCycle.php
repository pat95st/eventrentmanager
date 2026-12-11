<?php

declare(strict_types=1);

namespace App\Domain\RoutineMaintenance;

use DateTimeImmutable;

/**
 * Start of the current maintenance cycle of a unit for a template: set when
 * a last maintenance is entered by hand or a generated RMA is completed.
 * baselineReading is the counter reading at the start (null = derive it
 * from the readings).
 */
final class MaintenanceCycle
{
    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_RMA = 'rma';

    public function __construct(
        public readonly string $inventoryNumberId,
        public readonly string $templateId,
        public readonly DateTimeImmutable $startedAt,
        public readonly ?float $baselineReading,
        public readonly string $source,
    ) {
    }
}
