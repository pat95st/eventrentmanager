<?php

declare(strict_types=1);

namespace App\Application\Inspection;

use App\Domain\Inspection\InspectionSettings;
use App\Domain\Inspection\InspectionSettingsRepositoryInterface;
use App\Domain\Inspection\InspectionStatus;
use App\Domain\User\UserRepositoryInterface;
use DateTimeImmutable;

/**
 * Optional weekly e-mail with all inspections that need attention (due
 * soon within the lead time of the type, expired, missing or failed), see
 * bin/send-inspection-digest.php and Settings › Prüfungen › Wochenübersicht.
 */
final class InspectionDigestSender
{
    public function __construct(
        private readonly InspectionStatusService $status,
        private readonly InspectionSettingsRepositoryInterface $settings,
        private readonly UserRepositoryInterface $users,
        private readonly InspectionNotifier $notifier,
        private readonly ?\App\Application\Federation\LocalInstanceInterface $instance = null,
    ) {
    }

    /**
     * @param bool $force send even if it is not the configured weekday / already sent today
     * @return array{sent: bool, reason: string, entries: int, errors: string[]}
     */
    public function run(DateTimeImmutable $today, bool $force = false): array
    {
        $settings = $this->settings->get();
        if (!$settings->digestEnabled) {
            return ['sent' => false, 'reason' => 'Die Wochenübersicht ist deaktiviert.', 'entries' => 0, 'errors' => []];
        }
        if (!$force && !$settings->digestDue($today)) {
            return ['sent' => false, 'reason' => 'Heute ist kein Versandtag (oder bereits verschickt).', 'entries' => 0, 'errors' => []];
        }

        $entries = array_values(array_filter($this->status->overview($today), static fn (array $row) => $row['state']->status->needsAttention()));
        $recipients = [];
        foreach ($settings->digestUserIds as $userId) {
            $user = $this->users->findById($userId);
            if ($user !== null && $user->isActive) {
                $recipients[] = $user;
            }
        }
        if ($recipients === [] && $settings->digestEmails === []) {
            return ['sent' => false, 'reason' => 'Keine Empfänger hinterlegt.', 'entries' => count($entries), 'errors' => []];
        }

        $errors = [];
        if ($entries !== []) {
            $errors = $this->notifier->send(
                $recipients,
                $settings->digestEmails,
                sprintf('Prüfungen: %d mit Handlungsbedarf (Stand %s)', count($entries), $today->format('d.m.Y')),
                self::body($entries, $today),
                ($this->instance?->baseUrl() ?? '') . '/pruefungen',
            );
        }
        $this->settings->save(new InspectionSettings($settings->digestEnabled, $settings->digestWeekday, $settings->digestUserIds, $settings->digestEmails, $today));

        return [
            'sent' => $entries !== [],
            'reason' => $entries === [] ? 'Keine fälligen Prüfungen – keine E-Mail nötig.' : 'Verschickt.',
            'entries' => count($entries),
            'errors' => $errors,
        ];
    }

    /** @param list<array{inventoryNumberId: string, number: string, articleId: string, articleLabel: string, state: UnitInspectionState}> $entries */
    public static function body(array $entries, DateTimeImmutable $today): string
    {
        $groups = [
            InspectionStatus::Failed->value => [],
            InspectionStatus::Expired->value => [],
            InspectionStatus::Missing->value => [],
            InspectionStatus::DueSoon->value => [],
        ];
        foreach ($entries as $entry) {
            $groups[$entry['state']->status->value][] = $entry;
        }
        $lines = [sprintf('Übersicht der Prüfungen mit Handlungsbedarf, Stand %s.', $today->format('d.m.Y'))];
        foreach ($groups as $status => $groupEntries) {
            if ($groupEntries === []) {
                continue;
            }
            usort($groupEntries, static fn ($a, $b) => [$a['state']->dueDate()?->format('Y-m-d') ?? '', $a['number']] <=> [$b['state']->dueDate()?->format('Y-m-d') ?? '', $b['number']]);
            $lines[] = '';
            $lines[] = InspectionStatus::from($status)->label() . ' (' . count($groupEntries) . '):';
            foreach ($groupEntries as $entry) {
                $state = $entry['state'];
                $due = $state->dueDate() !== null ? ' – fällig ' . $state->dueDate()->format('d.m.Y') : '';
                $lines[] = sprintf('- %s %s: %s%s', $entry['number'], $entry['articleLabel'], $state->type->name, $due);
            }
        }

        return implode("\n", $lines);
    }
}
