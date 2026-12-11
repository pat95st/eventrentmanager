<?php

declare(strict_types=1);

namespace App\Domain\RoutineMaintenance;

use DateTimeImmutable;

/**
 * A template assigned to an article: optional article specific thresholds
 * and, for hours based rules, the watched hour counter.
 */
final class RoutineMaintenanceAssignment
{
    public function __construct(
        public readonly string $id,
        public readonly string $articleId,
        public readonly string $templateId,
        public ?string $counterId,
        public Thresholds $override,
        public readonly DateTimeImmutable $createdAt,
    ) {
    }

    public function effectiveThresholds(RoutineMaintenanceTemplate $template): Thresholds
    {
        return $template->thresholds->overriddenBy($this->override);
    }
}
