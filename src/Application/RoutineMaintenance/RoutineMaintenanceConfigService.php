<?php

declare(strict_types=1);

namespace App\Application\RoutineMaintenance;

use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Rma\RmaKind;
use App\Domain\RoutineMaintenance\DuePolicy;
use App\Domain\RoutineMaintenance\HourCounter;
use App\Domain\RoutineMaintenance\RoutineMaintenanceAssignment;
use App\Domain\RoutineMaintenance\RoutineMaintenanceConfigRepositoryInterface;
use App\Domain\RoutineMaintenance\RoutineMaintenanceSettings;
use App\Domain\RoutineMaintenance\RoutineMaintenanceSettingsRepositoryInterface;
use App\Domain\RoutineMaintenance\RoutineMaintenanceTemplate;
use App\Domain\RoutineMaintenance\Thresholds;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Configuration of routine maintenance: templates (Settings ›
 * Routine-Wartungen), hour counters and assigned templates of an article and
 * the daily digest.
 */
final class RoutineMaintenanceConfigService
{
    public function __construct(
        private readonly RoutineMaintenanceConfigRepositoryInterface $config,
        private readonly RoutineMaintenanceSettingsRepositoryInterface $settings,
    ) {
    }

    // --- Templates -------------------------------------------------------------

    /**
     * @param array<string, mixed> $data name, instructions, interval_hours, interval_rentals, interval_months,
     *        rma_kind, reset_counter, warn_percent, on_due, is_active, sort_order
     * @throws ValidationException
     */
    public function saveTemplate(?string $id, array $data): string
    {
        $existing = $id !== null && $id !== '' ? ($this->config->findTemplate($id) ?? throw new NotFoundException('Routine-Wartung wurde nicht gefunden.')) : null;
        $errors = [];
        $name = self::text($data['name'] ?? null, 150);
        if ($name === null) {
            $errors['name'] = 'Bitte einen Namen angeben.';
        }
        $thresholds = self::thresholds($data, $errors);
        if ($thresholds->isEmpty() && array_intersect_key($errors, ['interval_hours' => 1, 'interval_rentals' => 1, 'interval_months' => 1]) === []) {
            $errors['thresholds'] = 'Bitte mindestens einen Auslöser angeben: Betriebsstunden, Vermietungen oder Monate.';
        }
        $warnPercent = self::optionalInt($data['warn_percent'] ?? null, 1, 100, 'warn_percent', 'Die Vorwarnung muss zwischen 1 und 100 % liegen (100 = keine Vorwarnung).', $errors) ?? 90;
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $now = new DateTimeImmutable();
        $template = $existing ?? new RoutineMaintenanceTemplate(
            id: Uuid::v4(),
            name: (string) $name,
            instructions: null,
            thresholds: $thresholds,
            rmaKind: RmaKind::Eigenreparatur,
            resetCounter: false,
            warnPercent: 90,
            onDue: DuePolicy::Warn,
            isActive: true,
            sortOrder: 0,
            createdAt: $now,
            updatedAt: $now,
        );
        $template->name = (string) $name;
        $template->instructions = self::text($data['instructions'] ?? null, 5000);
        $template->thresholds = $thresholds;
        $template->rmaKind = RmaKind::tryFrom((string) ($data['rma_kind'] ?? '')) ?? RmaKind::Eigenreparatur;
        $template->resetCounter = !empty($data['reset_counter']);
        $template->warnPercent = $warnPercent;
        $template->onDue = DuePolicy::tryFrom((string) ($data['on_due'] ?? '')) ?? DuePolicy::Warn;
        $template->isActive = $existing === null || !empty($data['is_active']);
        $template->sortOrder = (int) ($data['sort_order'] ?? $template->sortOrder);
        $template->updatedAt = $now;
        $this->config->saveTemplate($template);

        return $template->id;
    }

    /** Deletes an unused template; a used one is deactivated instead. @return bool true = deleted */
    public function deleteTemplate(string $id): bool
    {
        $template = $this->config->findTemplate($id) ?? throw new NotFoundException('Routine-Wartung wurde nicht gefunden.');
        if ($this->config->isTemplateUsed($id)) {
            $template->isActive = false;
            $template->updatedAt = new DateTimeImmutable();
            $this->config->saveTemplate($template);

            return false;
        }
        $this->config->deleteTemplate($id);

        return true;
    }

    // --- Hour counters of an article ---------------------------------------------

    /** @throws ValidationException */
    public function saveCounter(string $articleId, ?string $counterId, ?string $rawName, bool $requiredOnReturn): string
    {
        $name = self::text($rawName, 100);
        if ($name === null) {
            throw new ValidationException(['name' => 'Bitte einen Namen für den Zähler angeben, z. B. „Lampe“ oder „Gerät“.']);
        }
        $existing = $this->config->countersForArticle($articleId);
        foreach ($existing as $other) {
            if ($other->id !== $counterId && mb_strtolower($other->name) === mb_strtolower($name)) {
                throw new ValidationException(['name' => sprintf('Einen Zähler „%s“ gibt es bei diesem Artikel bereits.', $name)]);
            }
        }
        if ($counterId !== null && $counterId !== '') {
            $counter = $this->config->findCounter($counterId);
            if ($counter === null || $counter->articleId !== $articleId) {
                throw new NotFoundException('Zähler wurde nicht gefunden.');
            }
            $counter->name = $name;
            $counter->requiredOnReturn = $requiredOnReturn;
        } else {
            $counter = new HourCounter(Uuid::v4(), $articleId, $name, $requiredOnReturn, count($existing));
        }
        $this->config->saveCounter($counter);

        return $counter->id;
    }

    public function deleteCounter(string $articleId, string $counterId): void
    {
        $counter = $this->config->findCounter($counterId);
        if ($counter === null || $counter->articleId !== $articleId) {
            throw new NotFoundException('Zähler wurde nicht gefunden.');
        }
        $this->config->deleteCounter($counterId);
    }

    // --- Templates assigned to an article -------------------------------------------

    /**
     * Replaces the assigned templates of an article.
     *
     * @param string[] $templateIds
     * @param array<string, array<string, mixed>> $details template id => counter_id, interval_hours, interval_rentals, interval_months
     * @throws ValidationException
     */
    public function saveAssignments(string $articleId, array $templateIds, array $details): void
    {
        $counters = [];
        foreach ($this->config->countersForArticle($articleId) as $counter) {
            $counters[$counter->id] = $counter;
        }
        $current = [];
        foreach ($this->config->assignmentsForArticle($articleId) as $assignment) {
            $current[$assignment->templateId] = $assignment;
        }

        $errors = [];
        $toSave = [];
        foreach (array_unique(array_filter($templateIds, 'is_string')) as $templateId) {
            $template = $this->config->findTemplate($templateId);
            if ($template === null) {
                continue;
            }
            $row = $details[$templateId] ?? [];
            $rowErrors = [];
            $override = self::thresholds($row, $rowErrors);
            foreach ($rowErrors as $message) {
                $errors['assignment.' . $templateId] = '„' . $template->name . '“: ' . $message;
            }
            $effective = $template->thresholds->overriddenBy($override);
            $counterId = trim((string) ($row['counter_id'] ?? ''));
            $counterId = $counterId !== '' && isset($counters[$counterId]) ? $counterId : null;
            if ($effective->hours !== null && $counterId === null) {
                $errors['assignment.' . $templateId] = sprintf(
                    '„%s“ wird nach Betriebsstunden ausgelöst: bitte den Stundenzähler auswählen%s.',
                    $template->name,
                    $counters === [] ? ' (zuerst unter „Stundenzähler“ einen Zähler anlegen)' : '',
                );
            }
            $existing = $current[$templateId] ?? null;
            $toSave[$templateId] = new RoutineMaintenanceAssignment(
                id: $existing?->id ?? Uuid::v4(),
                articleId: $articleId,
                templateId: $templateId,
                counterId: $effective->hours !== null ? $counterId : null,
                override: $override,
                createdAt: $existing?->createdAt ?? new DateTimeImmutable(),
            );
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        foreach ($current as $templateId => $assignment) {
            if (!isset($toSave[$templateId])) {
                $this->config->deleteAssignment($assignment->id);
            }
        }
        foreach ($toSave as $assignment) {
            $this->config->saveAssignment($assignment);
        }
    }

    // --- Digest ---------------------------------------------------------------------

    /**
     * @param string[] $userIds
     * @throws ValidationException
     */
    public function saveDigest(bool $enabled, array $userIds, string $rawEmails): void
    {
        $errors = [];
        $emails = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', $rawEmails) ?: []), static fn ($v) => $v !== '')));
        foreach ($emails as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $errors['digest_emails'] = sprintf('„%s“ ist keine gültige E-Mail-Adresse.', $email);
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $current = $this->settings->get();
        $this->settings->save(new RoutineMaintenanceSettings(
            $enabled,
            array_values(array_unique(array_filter($userIds, static fn ($id) => is_string($id) && $id !== ''))),
            $emails,
            $current->digestLastSentOn,
            $current->lastCheckAt,
        ));
    }

    // --- Helpers ----------------------------------------------------------------------

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $errors
     */
    private static function thresholds(array $data, array &$errors): Thresholds
    {
        $hours = null;
        $rawHours = str_replace([' ', ','], ['', '.'], trim((string) ($data['interval_hours'] ?? '')));
        if ($rawHours !== '') {
            if (!is_numeric($rawHours) || (float) $rawHours < 1 || (float) $rawHours > 100000) {
                $errors['interval_hours'] = 'Die Betriebsstunden müssen zwischen 1 und 100.000 liegen.';
            } else {
                $hours = round((float) $rawHours, 1);
            }
        }
        $rentals = self::optionalInt($data['interval_rentals'] ?? null, 1, 100000, 'interval_rentals', 'Die Anzahl Vermietungen muss zwischen 1 und 100.000 liegen.', $errors);
        $months = self::optionalInt($data['interval_months'] ?? null, 1, 240, 'interval_months', 'Das Intervall muss zwischen 1 und 240 Monaten liegen.', $errors);

        return new Thresholds($hours, $rentals, $months);
    }

    private static function text(mixed $value, int $maxLength): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : mb_substr($trimmed, 0, $maxLength);
    }

    /** @param array<string, string> $errors */
    private static function optionalInt(mixed $value, int $min, int $max, string $key, string $message, array &$errors): ?int
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return null;
        }
        $int = filter_var($raw, FILTER_VALIDATE_INT);
        if ($int === false || $int < $min || $int > $max) {
            $errors[$key] = $message;

            return null;
        }

        return $int;
    }
}
