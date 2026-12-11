<?php

declare(strict_types=1);

namespace App\Application\RoutineMaintenance;

use App\Application\Inspection\InspectionNotifier;
use App\Domain\RoutineMaintenance\MaintenanceStatus;
use App\Domain\RoutineMaintenance\RoutineMaintenanceSettings;
use App\Domain\RoutineMaintenance\RoutineMaintenanceSettingsRepositoryInterface;
use App\Domain\User\UserRepositoryInterface;
use DateTimeImmutable;

/**
 * Daily run of bin/check-routine-maintenance.php: checks all rules (creates
 * RMAs for due ones) and sends the optional daily digest of newly created
 * maintenance RMAs and maintenances that are due, in progress or due soon.
 */
final class RoutineMaintenanceDigestSender
{
    public function __construct(
        private readonly RoutineMaintenanceService $service,
        private readonly RoutineMaintenanceSettingsRepositoryInterface $settings,
        private readonly UserRepositoryInterface $users,
        private readonly InspectionNotifier $notifier,
        private readonly ?\App\Application\Federation\LocalInstanceInterface $instance = null,
    ) {
    }

    /**
     * @param bool $force send the digest even if it was already sent today
     * @return array{units: int, created: int, sent: bool, reason: string, errors: string[]}
     */
    public function run(DateTimeImmutable $today, bool $force = false, bool $sendDigest = true): array
    {
        $check = $this->service->checkAll($today);
        $settings = $this->settings->get();
        $settings->lastCheckAt = new DateTimeImmutable();
        $this->settings->save($settings);
        $result = ['units' => $check['units'], 'created' => count($check['created']), 'sent' => false, 'reason' => '', 'errors' => []];

        if (!$sendDigest) {
            return ['reason' => 'Prüfung ohne E-Mail.'] + $result;
        }
        if (!$settings->digestEnabled) {
            return ['reason' => 'Die tägliche Übersicht ist deaktiviert.'] + $result;
        }
        if (!$force && !$settings->digestDue($today)) {
            return ['reason' => 'Die Übersicht wurde heute bereits verschickt.'] + $result;
        }
        $recipients = [];
        foreach ($settings->digestUserIds as $userId) {
            $user = $this->users->findById($userId);
            if ($user !== null && $user->isActive) {
                $recipients[] = $user;
            }
        }
        if ($recipients === [] && $settings->digestEmails === []) {
            return ['reason' => 'Keine Empfänger hinterlegt.'] + $result;
        }

        $entries = $this->service->overview($today);
        if ($entries === [] && $check['created'] === []) {
            return ['reason' => 'Keine fälligen Routine-Wartungen – keine E-Mail nötig.'] + $result;
        }
        $errors = $this->notifier->send(
            $recipients,
            $settings->digestEmails,
            sprintf('Routine-Wartungen: %d neu angelegt, %d mit Handlungsbedarf (Stand %s)', count($check['created']), count($entries), $today->format('d.m.Y')),
            self::body($check['created'], $entries, $today),
            ($this->instance?->baseUrl() ?? '') . '/routine-wartungen',
        );
        $this->settings->save(new RoutineMaintenanceSettings($settings->digestEnabled, $settings->digestUserIds, $settings->digestEmails, $today, $settings->lastCheckAt));

        return ['sent' => true, 'reason' => 'Verschickt.', 'errors' => $errors] + $result;
    }

    /**
     * @param list<array{rmaId: string, number: string, articleLabel: string, template: string}> $created
     * @param list<array{inventoryNumberId: string, number: string, articleId: string, articleLabel: string, state: UnitMaintenanceState}> $entries
     */
    public static function body(array $created, array $entries, DateTimeImmutable $today): string
    {
        $lines = [sprintf('Übersicht der Routine-Wartungen, Stand %s.', $today->format('d.m.Y'))];
        if ($created !== []) {
            $lines[] = '';
            $lines[] = 'Heute automatisch angelegte RMA-Vorgänge (' . count($created) . '):';
            foreach ($created as $entry) {
                $lines[] = sprintf('- %s %s: %s', $entry['number'], $entry['articleLabel'], $entry['template']);
            }
        }
        $groups = [MaintenanceStatus::Due->value => [], MaintenanceStatus::InProgress->value => [], MaintenanceStatus::DueSoon->value => []];
        foreach ($entries as $entry) {
            $groups[$entry['state']->status()->value][] = $entry;
        }
        foreach ($groups as $status => $groupEntries) {
            if ($groupEntries === []) {
                continue;
            }
            $lines[] = '';
            $lines[] = MaintenanceStatus::from($status)->label() . ' (' . count($groupEntries) . '):';
            foreach ($groupEntries as $entry) {
                $lines[] = sprintf('- %s %s: %s (%s)', $entry['number'], $entry['articleLabel'], $entry['state']->template->name, $entry['state']->progress->describe());
            }
        }

        return implode("\n", $lines);
    }
}
