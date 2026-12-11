<?php

declare(strict_types=1);

namespace App\Application\RoutineMaintenance;

use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryNumber\InventoryNumber;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Rental\RentalIssuedItem;
use App\Domain\Rma\Rma;
use App\Domain\Rma\RmaRepositoryInterface;
use App\Domain\RoutineMaintenance\CounterReading;
use App\Domain\RoutineMaintenance\HourCounter;
use App\Domain\RoutineMaintenance\MaintenanceCycle;
use App\Domain\RoutineMaintenance\MaintenanceEvaluator;
use App\Domain\RoutineMaintenance\MaintenanceRmaLink;
use App\Domain\RoutineMaintenance\MaintenanceStatus;
use App\Domain\RoutineMaintenance\ReadingSource;
use App\Domain\RoutineMaintenance\RoutineMaintenanceConfigRepositoryInterface;
use App\Domain\RoutineMaintenance\RoutineMaintenanceUnitRepositoryInterface;
use App\Domain\RoutineMaintenance\Thresholds;
use App\Domain\RoutineMaintenance\UnitMaintenanceSettings;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Routine maintenance by operating hours, rentals or months: state of the
 * rules of a unit, recording of counter readings (return, manual, completed
 * maintenance) with plausibility checks, automatic creation of an RMA when a
 * rule is due and the start of the next cycle when that RMA is completed.
 */
final class RoutineMaintenanceService
{
    /** Error key of a reading that needs an explicit confirmation (more hours than possible). */
    public const CONFIRM_ERROR_KEY = 'confirmImplausible';

    /** @var string[] messages about RMAs created during this request */
    private array $notices = [];

    public function __construct(
        private readonly RoutineMaintenanceConfigRepositoryInterface $config,
        private readonly RoutineMaintenanceUnitRepositoryInterface $units,
        private readonly RmaRepositoryInterface $rmas,
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
    ) {
    }

    // --- State ---------------------------------------------------------------

    /** @return HourCounter[] counters of the unit's article (empty for units without hour meter) */
    public function countersForUnit(InventoryNumber $unit): array
    {
        if ($this->units->settingsFor($unit->id)->noHourMeter) {
            return [];
        }

        return $this->config->countersForArticle($unit->articleId);
    }

    /** @return array<string, ?CounterReading> counter id => latest reading */
    public function latestReadings(InventoryNumber $unit): array
    {
        $latest = [];
        foreach ($this->config->countersForArticle($unit->articleId) as $counter) {
            $latest[$counter->id] = null;
        }
        foreach ($this->units->readings($unit->id) as $reading) {
            $latest[$reading->counterId] = $reading; // oldest first, so the last one wins
        }

        return $latest;
    }

    /** @return UnitMaintenanceState[] */
    public function statesForUnit(InventoryNumber $unit, ?DateTimeImmutable $today = null): array
    {
        $today ??= new DateTimeImmutable('today');
        $assignments = $this->config->assignmentsForArticle($unit->articleId);
        if ($assignments === []) {
            return [];
        }
        $settings = $this->units->settingsFor($unit->id);
        $countersById = [];
        foreach ($this->config->countersForArticle($unit->articleId) as $counter) {
            $countersById[$counter->id] = $counter;
        }
        $openLinks = $this->openLinksForUnit($unit->id);

        $states = [];
        foreach ($assignments as $assignment) {
            $template = $this->config->findTemplate($assignment->templateId);
            if ($template === null || !$template->isActive) {
                continue;
            }
            $thresholds = $assignment->effectiveThresholds($template);
            $counter = null;
            $usesFallback = false;
            if ($thresholds->hours !== null) {
                if ($settings->noHourMeter) {
                    $thresholds = $thresholds->withoutHours($settings->fallbackRentals, $settings->fallbackMonths);
                    $usesFallback = true;
                } elseif ($assignment->counterId === null || !isset($countersById[$assignment->counterId])) {
                    $thresholds = new Thresholds(null, $thresholds->rentals, $thresholds->months);
                } else {
                    $counter = $countersById[$assignment->counterId];
                }
            }

            $cycle = $this->units->findCycle($unit->id, $template->id);
            $cycleStart = $cycle?->startedAt ?? max($assignment->createdAt, $unit->createdAt);
            $hoursUsed = $counter !== null
                ? MaintenanceEvaluator::hoursUsed($this->units->readings($unit->id, $counter->id), $cycleStart, $cycle?->baselineReading)
                : null;
            $rentals = $thresholds->rentals !== null ? $this->units->countReturnsSince($unit->id, $cycleStart) : 0;
            $progress = MaintenanceEvaluator::evaluate($thresholds, $hoursUsed, $rentals, $cycleStart, $today, $template->warnPercent);

            $openLink = $openLinks[$template->id] ?? null;
            if ($openLink !== null) {
                $progress = $progress->withStatus(MaintenanceStatus::InProgress);
            }
            $states[] = new UnitMaintenanceState($unit->id, $template, $assignment, $counter, $progress, $cycleStart, $openLink, $usesFallback);
        }

        return $states;
    }

    /**
     * All units with routine maintenances and their states.
     *
     * @return list<array{inventoryNumberId: string, number: string, articleId: string, articleLabel: string, state: UnitMaintenanceState}>
     */
    public function overview(?DateTimeImmutable $today = null, bool $onlyAttention = true): array
    {
        $rows = [];
        foreach ($this->units->unitsWithAssignments() as $row) {
            $unit = $this->inventoryNumbers->findById($row['inventoryNumberId']);
            if ($unit === null) {
                continue;
            }
            foreach ($this->statesForUnit($unit, $today) as $state) {
                if ($onlyAttention && !$state->status()->needsAttention()) {
                    continue;
                }
                $rows[] = $row + ['state' => $state];
            }
        }
        $rank = static fn (MaintenanceStatus $s): int => match ($s) {
            MaintenanceStatus::Due => 0,
            MaintenanceStatus::InProgress => 1,
            MaintenanceStatus::DueSoon => 2,
            default => 3,
        };
        usort($rows, static fn ($a, $b) => [$rank($a['state']->status()), -$a['state']->progress->ratio, $a['number']]
            <=> [$rank($b['state']->status()), -$b['state']->progress->ratio, $b['number']]);

        return $rows;
    }

    // --- Due rules -> RMA ------------------------------------------------------

    /**
     * Creates an RMA for every due rule of the unit without an open one.
     *
     * @return string[] ids of the created RMAs
     */
    public function evaluateUnit(InventoryNumber $unit, ?DateTimeImmutable $today = null): array
    {
        if ($unit->isRetired()) {
            return [];
        }
        $today ??= new DateTimeImmutable('today');
        $created = [];
        foreach ($this->statesForUnit($unit, $today) as $state) {
            if ($state->status() !== MaintenanceStatus::Due) {
                continue;
            }
            $now = new DateTimeImmutable();
            $summary = $state->progress->reachedSummary($today);
            $rma = new Rma(
                id: Uuid::v4(),
                inventoryNumberId: $unit->id,
                kind: $state->template->rmaKind,
                reason: mb_substr('Routine-Wartung „' . $state->template->name . '“ fällig: ' . $summary, 0, 500),
                serviceProvider: null,
                rmaReference: null,
                sentAt: null,
                returnedAt: null,
                notes: $state->template->instructions,
                workedHours: null,
                createdAt: $now,
                updatedAt: $now,
            );
            $this->rmas->save($rma);
            $this->units->saveRmaLink(new MaintenanceRmaLink($rma->id, $unit->id, $state->template->id, mb_substr($summary, 0, 255), null, $now));
            $created[] = $rma->id;
            $this->notices[] = sprintf('%s: Routine-Wartung „%s“ ist fällig, ein RMA-Vorgang wurde angelegt.', $unit->number, $state->template->name);
        }

        return $created;
    }

    /**
     * Daily check (cron, "Jetzt prüfen"): completes maintenances whose RMA
     * was closed elsewhere and creates RMAs for due rules of all units.
     *
     * @return array{units: int, created: list<array{rmaId: string, number: string, articleLabel: string, template: string}>}
     */
    public function checkAll(?DateTimeImmutable $today = null): array
    {
        foreach ($this->units->openRmaLinks() as $link) {
            $this->syncLink($link);
        }
        $units = 0;
        $created = [];
        foreach ($this->units->unitsWithAssignments() as $row) {
            $unit = $this->inventoryNumbers->findById($row['inventoryNumberId']);
            if ($unit === null) {
                continue;
            }
            $units++;
            foreach ($this->evaluateUnit($unit, $today) as $rmaId) {
                $link = $this->units->findRmaLink($rmaId);
                $created[] = [
                    'rmaId' => $rmaId,
                    'number' => $row['number'],
                    'articleLabel' => $row['articleLabel'],
                    'template' => $link !== null ? ($this->config->findTemplate($link->templateId)?->name ?? '') : '',
                ];
            }
        }

        return ['units' => $units, 'created' => $created];
    }

    /** @return string[] messages about RMAs created since the last call */
    public function pullNotices(): array
    {
        $notices = $this->notices;
        $this->notices = [];

        return $notices;
    }

    // --- Counter readings ----------------------------------------------------

    /**
     * Validates raw readings and returns the values to record.
     *
     * @param array<string, array{value?: mixed, reset?: mixed}> $input counter id => raw value and reset flag
     * @param bool $atReturn counters marked "required on return" must be given
     * @param DateTimeImmutable|null $runningSince the unit could only run since then (issue of the rental)
     * @return array<string, array{value: float, reset: bool}>
     * @throws ValidationException
     */
    public function validateReadings(InventoryNumber $unit, array $input, bool $atReturn, bool $confirmImplausible, ?DateTimeImmutable $runningSince = null, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        $errors = [];
        $result = [];
        $latest = $this->latestReadings($unit);
        foreach ($this->countersForUnit($unit) as $counter) {
            $raw = trim((string) ($input[$counter->id]['value'] ?? ''));
            $reset = !empty($input[$counter->id]['reset']);
            $key = 'counter.' . $counter->id;
            if ($raw === '') {
                if ($atReturn && $counter->requiredOnReturn) {
                    $errors[$key] = sprintf('%s: Bitte den Zählerstand „%s“ eintragen.', $unit->number, $counter->name);
                }
                continue;
            }
            $value = self::parseHours($raw);
            if ($value === null) {
                $errors[$key] = sprintf('%s: Der Zählerstand „%s“ muss eine Zahl zwischen 0 und 999.999 sein.', $unit->number, $counter->name);
                continue;
            }
            $previous = $latest[$counter->id] ?? null;
            if ($previous !== null && !$reset) {
                if ($value < $previous->value) {
                    $errors[$key] = sprintf(
                        '%s: Der Zählerstand „%s“ (%s h) ist kleiner als der letzte Stand (%s h vom %s). Wurde der Zähler zurückgesetzt oder getauscht, bitte „Zähler zurückgesetzt/getauscht“ ankreuzen.',
                        $unit->number,
                        $counter->name,
                        Thresholds::formatHours($value),
                        Thresholds::formatHours($previous->value),
                        $previous->recordedAt->format('d.m.Y'),
                    );
                    continue;
                }
                $since = $runningSince !== null && $runningSince > $previous->recordedAt ? $runningSince : $previous->recordedAt;
                $possible = max(0, $now->getTimestamp() - $since->getTimestamp()) / 3600;
                if (!$confirmImplausible && $value - $previous->value > $possible + 1) {
                    $errors[self::CONFIRM_ERROR_KEY] = sprintf(
                        '%s: Der Zähler „%s“ ist um %s h gestiegen, seit dem %s sind aber nur %s h vergangen. Bitte den Wert prüfen und „Wert trotzdem übernehmen“ ankreuzen.',
                        $unit->number,
                        $counter->name,
                        Thresholds::formatHours($value - $previous->value),
                        $since->format('d.m.Y H:i'),
                        Thresholds::formatHours(floor($possible)),
                    );
                }
            }
            $result[$counter->id] = ['value' => $value, 'reset' => $reset];
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $result;
    }

    /**
     * Records validated readings (see validateReadings()).
     *
     * @param array<string, array{value: float, reset: bool}> $readings
     */
    public function recordReadings(
        InventoryNumber $unit,
        array $readings,
        ReadingSource $source,
        ?string $userId,
        ?string $userName,
        ?string $rentalId = null,
        ?string $issuedItemId = null,
        ?string $rmaId = null,
        ?string $note = null,
        ?DateTimeImmutable $at = null,
    ): void {
        $at ??= new DateTimeImmutable();
        foreach ($readings as $counterId => $reading) {
            $this->units->saveReading(new CounterReading(
                id: Uuid::v4(),
                inventoryNumberId: $unit->id,
                counterId: $counterId,
                value: $reading['value'],
                isReset: $reading['reset'],
                source: $source,
                rentalId: $rentalId,
                issuedItemId: $issuedItemId,
                rmaId: $rmaId,
                userId: $userId,
                userName: $userName,
                note: $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null,
                recordedAt: $at,
            ));
        }
    }

    /**
     * Manual reading on the unit page: validate, record and check the rules.
     *
     * @param array<string, array{value?: mixed, reset?: mixed}> $input
     * @throws ValidationException
     */
    public function recordManual(InventoryNumber $unit, array $input, bool $confirmImplausible, ?string $userId, ?string $userName, ?string $note = null): int
    {
        $readings = $this->validateReadings($unit, $input, false, $confirmImplausible);
        if ($readings === []) {
            throw new ValidationException(['counter' => 'Bitte mindestens einen Zählerstand eintragen.']);
        }
        $this->recordReadings($unit, $readings, ReadingSource::Manual, $userId, $userName, note: $note);
        $this->evaluateUnit($unit);

        return count($readings);
    }

    /** Deletes a wrong reading; only the latest reading of a counter can be deleted. */
    public function deleteReading(InventoryNumber $unit, string $readingId): void
    {
        $reading = $this->units->findReading($readingId);
        if ($reading === null || $reading->inventoryNumberId !== $unit->id) {
            throw new NotFoundException('Zählerstand wurde nicht gefunden.');
        }
        $readings = $this->units->readings($unit->id, $reading->counterId);
        $latest = $readings[count($readings) - 1] ?? null;
        if ($latest === null || $latest->id !== $reading->id) {
            throw new ValidationException(['reading' => 'Nur der jüngste Zählerstand eines Zählers kann gelöscht werden.']);
        }
        $this->units->deleteReading($reading->id);
    }

    // --- Return ----------------------------------------------------------------

    /**
     * Validates the readings entered at the return of an issued unit, before
     * the return is saved (required counters, plausibility).
     *
     * @param array<string, array{value?: mixed, reset?: mixed}> $input
     * @return array<string, array{value: float, reset: bool}>
     * @throws ValidationException
     */
    public function prepareReturn(RentalIssuedItem $issuedItem, array $input, bool $confirmImplausible): array
    {
        $unit = $this->inventoryNumbers->findById($issuedItem->inventoryNumberId);
        if ($unit === null) {
            return [];
        }

        return $this->validateReadings($unit, $input, true, $confirmImplausible, $issuedItem->issuedAt);
    }

    /**
     * After the return was saved: records the readings and checks the rules
     * (the return also counts as one more rental).
     *
     * @param array<string, array{value: float, reset: bool}> $readings
     */
    public function completeReturn(RentalIssuedItem $issuedItem, array $readings, ?string $userId, ?string $userName): void
    {
        $unit = $this->inventoryNumbers->findById($issuedItem->inventoryNumberId);
        if ($unit === null) {
            return;
        }
        $this->recordReadings($unit, $readings, ReadingSource::Return, $userId, $userName, $issuedItem->rentalId, $issuedItem->id, at: $issuedItem->returnedAt);
        $this->evaluateUnit($unit);
    }

    /** The return was undone: the rental no longer counts, its readings are removed. */
    public function undoReturn(string $issuedItemId): void
    {
        foreach ($this->units->readingsForIssuedItem($issuedItemId) as $reading) {
            $this->units->deleteReading($reading->id);
        }
    }

    // --- Completion of a maintenance -------------------------------------------

    /** The routine maintenance an RMA was created for, if any. */
    public function linkForRma(string $rmaId): ?MaintenanceRmaLink
    {
        return $this->units->findRmaLink($rmaId);
    }

    /** Hour counter the rule of a generated RMA watches (to ask for the reading when it is completed). */
    public function counterForRma(string $rmaId): ?HourCounter
    {
        $link = $this->units->findRmaLink($rmaId);
        $unit = $link !== null ? $this->inventoryNumbers->findById($link->inventoryNumberId) : null;
        if ($link === null || $unit === null || $this->units->settingsFor($unit->id)->noHourMeter) {
            return null;
        }
        foreach ($this->config->assignmentsForArticle($unit->articleId) as $assignment) {
            if ($assignment->templateId === $link->templateId && $assignment->counterId !== null) {
                return $this->config->findCounter($assignment->counterId);
            }
        }

        return null;
    }

    /** @throws ValidationException */
    public function assertValidCompletionReading(?string $raw): void
    {
        if ($raw !== null && trim($raw) !== '' && self::parseHours($raw) === null) {
            throw new ValidationException(['counterReading' => 'Der Zählerstand muss eine Zahl zwischen 0 und 999.999 sein.']);
        }
    }

    /**
     * A generated RMA was completed: records the counter reading (0 when the
     * template resets the counter) and starts the next cycle. Does nothing
     * for other RMAs or when the maintenance was already completed.
     */
    public function completeMaintenance(Rma $rma, ?string $rawReading, ?string $userId, ?string $userName): bool
    {
        $link = $this->units->findRmaLink($rma->id);
        if ($link === null || $link->completedAt !== null || $rma->returnedAt === null) {
            return false;
        }
        $unit = $this->inventoryNumbers->findById($link->inventoryNumberId);
        $template = $this->config->findTemplate($link->templateId);
        if ($unit === null || $template === null) {
            return false;
        }
        $now = new DateTimeImmutable();
        $startedAt = $rma->returnedAt->format('Y-m-d') >= $now->format('Y-m-d') ? $now : $rma->returnedAt->setTime(23, 59, 59);

        $baseline = null;
        $counter = $this->counterForRma($rma->id);
        if ($counter !== null) {
            $latest = $this->latestReadings($unit)[$counter->id] ?? null;
            $value = $template->resetCounter ? 0.0 : self::parseHours((string) $rawReading);
            if ($value !== null) {
                $this->recordReadings(
                    $unit,
                    [$counter->id => ['value' => $value, 'reset' => $latest !== null && $value < $latest->value]],
                    ReadingSource::Rma,
                    $userId,
                    $userName,
                    rmaId: $rma->id,
                    at: $startedAt,
                );
                $baseline = $value;
            } else {
                $baseline = $latest?->value;
            }
        }

        $this->units->saveCycle(new MaintenanceCycle($unit->id, $template->id, $startedAt, $baseline, MaintenanceCycle::SOURCE_RMA));
        $link->completedAt = $now;
        $this->units->saveRmaLink($link);

        return true;
    }

    /**
     * Enters the last maintenance of a unit by hand (units that were in use
     * before the rule was assigned): starts the cycle at that date.
     *
     * @throws ValidationException
     */
    public function recordLastMaintenance(InventoryNumber $unit, string $templateId, ?string $rawDate, ?string $rawReading): void
    {
        $assigned = array_filter($this->config->assignmentsForArticle($unit->articleId), static fn ($a) => $a->templateId === $templateId);
        if ($assigned === []) {
            throw new NotFoundException('Diese Routine-Wartung ist dem Artikel nicht zugeordnet.');
        }
        $errors = [];
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', trim((string) $rawDate)) ?: null;
        if ($date === null || $date > new DateTimeImmutable('today')) {
            $errors['date'] = 'Bitte das Datum der letzten Wartung angeben (nicht in der Zukunft).';
        }
        $reading = null;
        if ($rawReading !== null && trim($rawReading) !== '') {
            $reading = self::parseHours($rawReading);
            if ($reading === null) {
                $errors['reading'] = 'Der Zählerstand muss eine Zahl zwischen 0 und 999.999 sein.';
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $this->units->saveCycle(new MaintenanceCycle($unit->id, $templateId, $date->setTime(23, 59, 59), $reading, MaintenanceCycle::SOURCE_MANUAL));
        $this->evaluateUnit($unit);
    }

    // --- Unit settings -----------------------------------------------------------

    /**
     * "No hour meter" for a unit: a fallback (rentals and/or months) is required.
     *
     * @throws ValidationException
     */
    public function saveUnitSettings(InventoryNumber $unit, bool $noHourMeter, ?string $rawRentals, ?string $rawMonths): void
    {
        $errors = [];
        $rentals = self::optionalInt($rawRentals, 1, 100000, 'fallbackRentals', 'Die Anzahl Vermietungen muss zwischen 1 und 100.000 liegen.', $errors);
        $months = self::optionalInt($rawMonths, 1, 240, 'fallbackMonths', 'Das Intervall muss zwischen 1 und 240 Monaten liegen.', $errors);
        if ($noHourMeter && $rentals === null && $months === null && $errors === []) {
            $errors['fallback'] = 'Ohne Stundenzähler braucht das Exemplar einen Ersatzauslöser: nach Vermietungen und/oder Monaten.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $this->units->saveSettings(new UnitMaintenanceSettings($unit->id, $noHourMeter, $noHourMeter ? $rentals : null, $noHourMeter ? $months : null));
        $this->evaluateUnit($unit);
    }

    public function settingsFor(InventoryNumber $unit): UnitMaintenanceSettings
    {
        return $this->units->settingsFor($unit->id);
    }

    /** @return CounterReading[] newest first */
    public function history(InventoryNumber $unit): array
    {
        return array_reverse($this->units->readings($unit->id));
    }

    /** @return MaintenanceRmaLink[] */
    public function rmaLinks(InventoryNumber $unit): array
    {
        return $this->units->rmaLinksForUnit($unit->id);
    }

    // --- Helpers -------------------------------------------------------------------

    public static function parseHours(string $raw): ?float
    {
        $normalized = str_replace([' ', ','], ['', '.'], trim($raw));
        if ($normalized === '' || !is_numeric($normalized)) {
            return null;
        }
        $value = round((float) $normalized, 1);

        return $value < 0 || $value > 999999.9 ? null : $value;
    }

    /** @return array<string, MaintenanceRmaLink> template id => open link */
    private function openLinksForUnit(string $inventoryNumberId): array
    {
        $open = [];
        foreach ($this->units->rmaLinksForUnit($inventoryNumberId) as $link) {
            if ($link->completedAt === null && !$this->syncLink($link)) {
                $open[$link->templateId] ??= $link;
            }
        }

        return $open;
    }

    /**
     * Completes a maintenance whose RMA was closed without the completion
     * step (e.g. outside the RMA form). @return bool true = completed now
     */
    private function syncLink(MaintenanceRmaLink $link): bool
    {
        $rma = $this->rmas->findById($link->rmaId);
        if ($rma === null || $rma->returnedAt === null) {
            return false;
        }

        return $this->completeMaintenance($rma, null, null, null);
    }

    /** @param array<string, string> $errors */
    private static function optionalInt(?string $value, int $min, int $max, string $key, string $message, array &$errors): ?int
    {
        $raw = trim((string) $value);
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
