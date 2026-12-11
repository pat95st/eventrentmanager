<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Rma\RmaKind;
use App\Domain\RoutineMaintenance\DuePolicy;
use App\Domain\RoutineMaintenance\HourCounter;
use App\Domain\RoutineMaintenance\RoutineMaintenanceAssignment;
use App\Domain\RoutineMaintenance\RoutineMaintenanceConfigRepositoryInterface;
use App\Domain\RoutineMaintenance\RoutineMaintenanceTemplate;
use App\Domain\RoutineMaintenance\Thresholds;
use DateTimeImmutable;
use PDO;

final class MariadbRoutineMaintenanceConfigRepository implements RoutineMaintenanceConfigRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function saveTemplate(RoutineMaintenanceTemplate $template): void
    {
        $this->pdo->prepare(
            'INSERT INTO routine_maintenance_templates
                (id, name, instructions, interval_hours, interval_rentals, interval_months, rma_kind, reset_counter, warn_percent, on_due, is_active, sort_order, created_at, updated_at)
             VALUES (:id, :name, :instructions, :hours, :rentals, :months, :rma_kind, :reset_counter, :warn_percent, :on_due, :is_active, :sort_order, :created_at, :updated_at)
             ON DUPLICATE KEY UPDATE name = VALUES(name), instructions = VALUES(instructions), interval_hours = VALUES(interval_hours),
                interval_rentals = VALUES(interval_rentals), interval_months = VALUES(interval_months), rma_kind = VALUES(rma_kind),
                reset_counter = VALUES(reset_counter), warn_percent = VALUES(warn_percent), on_due = VALUES(on_due),
                is_active = VALUES(is_active), sort_order = VALUES(sort_order), updated_at = VALUES(updated_at)'
        )->execute([
            'id' => $template->id,
            'name' => $template->name,
            'instructions' => $template->instructions,
            'hours' => $template->thresholds->hours,
            'rentals' => $template->thresholds->rentals,
            'months' => $template->thresholds->months,
            'rma_kind' => $template->rmaKind->value,
            'reset_counter' => (int) $template->resetCounter,
            'warn_percent' => $template->warnPercent,
            'on_due' => $template->onDue->value,
            'is_active' => (int) $template->isActive,
            'sort_order' => $template->sortOrder,
            'created_at' => $template->createdAt->format('Y-m-d H:i:s'),
            'updated_at' => $template->updatedAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function findTemplate(string $id): ?RoutineMaintenanceTemplate
    {
        $stmt = $this->pdo->prepare('SELECT * FROM routine_maintenance_templates WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? self::hydrateTemplate($row) : null;
    }

    public function findAllTemplates(bool $onlyActive = false): array
    {
        $rows = $this->pdo->query(
            'SELECT * FROM routine_maintenance_templates' . ($onlyActive ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order, name'
        )->fetchAll(PDO::FETCH_ASSOC);

        return array_map(self::hydrateTemplate(...), $rows);
    }

    public function countArticlesWithTemplate(string $templateId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM article_routine_maintenances WHERE template_id = :id');
        $stmt->execute(['id' => $templateId]);

        return (int) $stmt->fetchColumn();
    }

    public function isTemplateUsed(string $templateId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT (SELECT COUNT(*) FROM article_routine_maintenances WHERE template_id = :a)
                  + (SELECT COUNT(*) FROM routine_maintenance_rmas WHERE template_id = :b)
                  + (SELECT COUNT(*) FROM routine_maintenance_cycles WHERE template_id = :c)'
        );
        $stmt->execute(['a' => $templateId, 'b' => $templateId, 'c' => $templateId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function deleteTemplate(string $id): void
    {
        $this->pdo->prepare('DELETE FROM routine_maintenance_templates WHERE id = :id')->execute(['id' => $id]);
    }

    public function countersForArticle(string $articleId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM article_hour_counters WHERE article_id = :id ORDER BY sort_order, name');
        $stmt->execute(['id' => $articleId]);

        return array_map(self::hydrateCounter(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function findCounter(string $id): ?HourCounter
    {
        $stmt = $this->pdo->prepare('SELECT * FROM article_hour_counters WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? self::hydrateCounter($row) : null;
    }

    public function saveCounter(HourCounter $counter): void
    {
        $this->pdo->prepare(
            'INSERT INTO article_hour_counters (id, article_id, name, required_on_return, sort_order)
             VALUES (:id, :article_id, :name, :required, :sort_order)
             ON DUPLICATE KEY UPDATE name = VALUES(name), required_on_return = VALUES(required_on_return), sort_order = VALUES(sort_order)'
        )->execute([
            'id' => $counter->id,
            'article_id' => $counter->articleId,
            'name' => $counter->name,
            'required' => (int) $counter->requiredOnReturn,
            'sort_order' => $counter->sortOrder,
        ]);
    }

    public function deleteCounter(string $id): void
    {
        $this->pdo->prepare('DELETE FROM article_hour_counters WHERE id = :id')->execute(['id' => $id]);
    }

    public function assignmentsForArticle(string $articleId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ar.* FROM article_routine_maintenances ar
             JOIN routine_maintenance_templates t ON t.id = ar.template_id
             WHERE ar.article_id = :id ORDER BY t.sort_order, t.name'
        );
        $stmt->execute(['id' => $articleId]);

        return array_map(self::hydrateAssignment(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function findAssignment(string $id): ?RoutineMaintenanceAssignment
    {
        $stmt = $this->pdo->prepare('SELECT * FROM article_routine_maintenances WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? self::hydrateAssignment($row) : null;
    }

    public function saveAssignment(RoutineMaintenanceAssignment $assignment): void
    {
        $this->pdo->prepare(
            'INSERT INTO article_routine_maintenances (id, article_id, template_id, counter_id, interval_hours, interval_rentals, interval_months, created_at)
             VALUES (:id, :article_id, :template_id, :counter_id, :hours, :rentals, :months, :created_at)
             ON DUPLICATE KEY UPDATE counter_id = VALUES(counter_id), interval_hours = VALUES(interval_hours),
                interval_rentals = VALUES(interval_rentals), interval_months = VALUES(interval_months)'
        )->execute([
            'id' => $assignment->id,
            'article_id' => $assignment->articleId,
            'template_id' => $assignment->templateId,
            'counter_id' => $assignment->counterId,
            'hours' => $assignment->override->hours,
            'rentals' => $assignment->override->rentals,
            'months' => $assignment->override->months,
            'created_at' => $assignment->createdAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function deleteAssignment(string $id): void
    {
        $this->pdo->prepare('DELETE FROM article_routine_maintenances WHERE id = :id')->execute(['id' => $id]);
    }

    /** @param array<string, mixed> $row */
    private static function hydrateTemplate(array $row): RoutineMaintenanceTemplate
    {
        return new RoutineMaintenanceTemplate(
            id: (string) $row['id'],
            name: (string) $row['name'],
            instructions: $row['instructions'] !== null ? (string) $row['instructions'] : null,
            thresholds: self::thresholds($row),
            rmaKind: RmaKind::tryFrom((string) $row['rma_kind']) ?? RmaKind::Eigenreparatur,
            resetCounter: (bool) $row['reset_counter'],
            warnPercent: (int) $row['warn_percent'],
            onDue: DuePolicy::tryFrom((string) $row['on_due']) ?? DuePolicy::Warn,
            isActive: (bool) $row['is_active'],
            sortOrder: (int) $row['sort_order'],
            createdAt: new DateTimeImmutable((string) $row['created_at']),
            updatedAt: new DateTimeImmutable((string) $row['updated_at']),
        );
    }

    /** @param array<string, mixed> $row */
    private static function hydrateCounter(array $row): HourCounter
    {
        return new HourCounter((string) $row['id'], (string) $row['article_id'], (string) $row['name'], (bool) $row['required_on_return'], (int) $row['sort_order']);
    }

    /** @param array<string, mixed> $row */
    private static function hydrateAssignment(array $row): RoutineMaintenanceAssignment
    {
        return new RoutineMaintenanceAssignment(
            id: (string) $row['id'],
            articleId: (string) $row['article_id'],
            templateId: (string) $row['template_id'],
            counterId: $row['counter_id'] !== null ? (string) $row['counter_id'] : null,
            override: self::thresholds($row),
            createdAt: new DateTimeImmutable((string) $row['created_at']),
        );
    }

    /** @param array<string, mixed> $row */
    private static function thresholds(array $row): Thresholds
    {
        return new Thresholds(
            $row['interval_hours'] !== null ? (float) $row['interval_hours'] : null,
            $row['interval_rentals'] !== null ? (int) $row['interval_rentals'] : null,
            $row['interval_months'] !== null ? (int) $row['interval_months'] : null,
        );
    }
}
