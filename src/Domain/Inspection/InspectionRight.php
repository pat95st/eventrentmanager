<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

/**
 * Inspection right created by the administrator (e.g. "Elektrofachkraft"),
 * assigned to inspection types and to users (optionally with an end date).
 */
final class InspectionRight
{
    public function __construct(
        public readonly string $id,
        public string $name,
        public ?string $description,
        public bool $isActive,
    ) {
    }
}
