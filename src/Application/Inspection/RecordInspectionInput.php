<?php

declare(strict_types=1);

namespace App\Application\Inspection;

/** Raw form/API input for recording or updating an inspection. */
final class RecordInspectionInput
{
    /** @param array<string, ?string> $values field id => raw value */
    public function __construct(
        public readonly string $inventoryNumberId,
        public readonly string $inspectionTypeId,
        public readonly ?string $inspectedAt,      // 'Y-m-d', empty = today
        public readonly ?string $intervalMonths,   // empty = effective default
        public readonly ?bool $passed,             // null = derive from the limits
        public readonly ?string $overrideReason,
        public readonly ?string $providerId,       // empty = internal inspection
        public readonly ?string $inspectorName,
        public readonly ?string $notes,
        public readonly array $values = [],
    ) {
    }
}
