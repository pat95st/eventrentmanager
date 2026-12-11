<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\RoutineMaintenance\HourCounter;
use App\Domain\RoutineMaintenance\RoutineMaintenanceAssignment;
use App\Domain\RoutineMaintenance\RoutineMaintenanceConfigRepositoryInterface;
use App\Domain\RoutineMaintenance\RoutineMaintenanceTemplate;

final class InMemoryRoutineMaintenanceConfigRepository implements RoutineMaintenanceConfigRepositoryInterface
{
    /** @var array<string, RoutineMaintenanceTemplate> */
    public array $templates = [];
    /** @var array<string, HourCounter> */
    public array $counters = [];
    /** @var array<string, RoutineMaintenanceAssignment> */
    public array $assignments = [];
    /** @var array<string, bool> template ids with generated RMAs / cycles */
    public array $usedTemplates = [];

    public function saveTemplate(RoutineMaintenanceTemplate $template): void
    {
        $this->templates[$template->id] = $template;
    }

    public function findTemplate(string $id): ?RoutineMaintenanceTemplate
    {
        return $this->templates[$id] ?? null;
    }

    public function findAllTemplates(bool $onlyActive = false): array
    {
        return array_values(array_filter($this->templates, static fn ($t) => !$onlyActive || $t->isActive));
    }

    public function countArticlesWithTemplate(string $templateId): int
    {
        return count(array_filter($this->assignments, static fn ($a) => $a->templateId === $templateId));
    }

    public function isTemplateUsed(string $templateId): bool
    {
        return isset($this->usedTemplates[$templateId]) || $this->countArticlesWithTemplate($templateId) > 0;
    }

    public function deleteTemplate(string $id): void
    {
        unset($this->templates[$id]);
    }

    public function countersForArticle(string $articleId): array
    {
        $counters = array_values(array_filter($this->counters, static fn ($c) => $c->articleId === $articleId));
        usort($counters, static fn ($a, $b) => [$a->sortOrder, $a->name] <=> [$b->sortOrder, $b->name]);

        return $counters;
    }

    public function findCounter(string $id): ?HourCounter
    {
        return $this->counters[$id] ?? null;
    }

    public function saveCounter(HourCounter $counter): void
    {
        $this->counters[$counter->id] = $counter;
    }

    public function deleteCounter(string $id): void
    {
        unset($this->counters[$id]);
    }

    public function assignmentsForArticle(string $articleId): array
    {
        return array_values(array_filter($this->assignments, static fn ($a) => $a->articleId === $articleId));
    }

    public function findAssignment(string $id): ?RoutineMaintenanceAssignment
    {
        return $this->assignments[$id] ?? null;
    }

    public function saveAssignment(RoutineMaintenanceAssignment $assignment): void
    {
        $this->assignments[$assignment->id] = $assignment;
    }

    public function deleteAssignment(string $id): void
    {
        unset($this->assignments[$id]);
    }
}
