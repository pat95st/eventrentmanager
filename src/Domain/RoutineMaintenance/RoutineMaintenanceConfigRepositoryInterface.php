<?php

declare(strict_types=1);

namespace App\Domain\RoutineMaintenance;

/** Templates, hour counters of articles and the templates assigned to articles. */
interface RoutineMaintenanceConfigRepositoryInterface
{
    public function saveTemplate(RoutineMaintenanceTemplate $template): void;

    public function findTemplate(string $id): ?RoutineMaintenanceTemplate;

    /** @return RoutineMaintenanceTemplate[] ordered by sort order and name */
    public function findAllTemplates(bool $onlyActive = false): array;

    /** Number of articles the template is assigned to. */
    public function countArticlesWithTemplate(string $templateId): int;

    /** Whether the template is assigned or has generated RMAs / cycles. */
    public function isTemplateUsed(string $templateId): bool;

    public function deleteTemplate(string $id): void;

    /** @return HourCounter[] ordered by sort order and name */
    public function countersForArticle(string $articleId): array;

    public function findCounter(string $id): ?HourCounter;

    public function saveCounter(HourCounter $counter): void;

    /** Deletes the counter including its readings. */
    public function deleteCounter(string $id): void;

    /** @return RoutineMaintenanceAssignment[] */
    public function assignmentsForArticle(string $articleId): array;

    public function findAssignment(string $id): ?RoutineMaintenanceAssignment;

    public function saveAssignment(RoutineMaintenanceAssignment $assignment): void;

    public function deleteAssignment(string $id): void;
}
