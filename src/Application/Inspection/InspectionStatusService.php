<?php

declare(strict_types=1);

namespace App\Application\Inspection;

use App\Domain\Inspection\InspectionAssignmentRepositoryInterface;
use App\Domain\Inspection\InspectionGate;
use App\Domain\Inspection\InspectionReleaseRepositoryInterface;
use App\Domain\Inspection\InspectionRepositoryInterface;
use App\Domain\Inspection\InspectionStatus;
use App\Domain\Inspection\InspectionType;
use App\Domain\Inspection\InspectionTypeRepositoryInterface;
use App\Domain\Inspection\RentalInspectionConfirmationRepositoryInterface;
use DateTimeImmutable;

/**
 * Computes the inspection state of units (status, due date, issue gate,
 * active releases) from the assigned types, the latest inspections and the
 * releases. Single place for the inventory page, the due list, the issue
 * checklist, the statistics and the weekly digest.
 */
final class InspectionStatusService
{
    /** @var array<string, InspectionType>|null */
    private ?array $typeCache = null;

    public function __construct(
        private readonly InspectionTypeRepositoryInterface $types,
        private readonly InspectionAssignmentRepositoryInterface $assignments,
        private readonly InspectionRepositoryInterface $inspections,
        private readonly InspectionReleaseRepositoryInterface $releases,
        private readonly ?RentalInspectionConfirmationRepositoryInterface $confirmations = null,
    ) {
    }

    /** @return array<string, InspectionType> all types by id */
    public function typesById(): array
    {
        if ($this->typeCache === null) {
            $this->typeCache = [];
            foreach ($this->types->findAll() as $type) {
                $this->typeCache[$type->id] = $type;
            }
        }

        return $this->typeCache;
    }

    /**
     * @param array<string, string> $unitArticles inventory number id => article id
     * @param array{id: string, until: DateTimeImmutable}|null $rental for the issue gate (expiry checked against the end of the rental)
     * @return array<string, UnitInspectionState[]> inventory number id => states of the active assigned types
     */
    public function statesForUnits(array $unitArticles, DateTimeImmutable $today, ?array $rental = null): array
    {
        if ($unitArticles === []) {
            return [];
        }
        $assignmentsByArticle = $this->assignments->forArticles(array_values($unitArticles));
        $unitIds = array_keys($unitArticles);
        $relevantUnits = array_values(array_filter($unitIds, static fn ($id) => isset($assignmentsByArticle[$unitArticles[$id]])));
        if ($relevantUnits === []) {
            return [];
        }
        $latest = $this->inspections->latestByUnits($relevantUnits);
        $releases = $this->releases->forUnits($relevantUnits);
        $confirmed = [];
        if ($rental !== null && $this->confirmations !== null) {
            foreach ($this->confirmations->findByRental($rental['id']) as $confirmation) {
                $confirmed[$confirmation->inventoryNumberId . '|' . $confirmation->inspectionTypeId] = true;
            }
        }
        $types = $this->typesById();

        $result = [];
        foreach ($relevantUnits as $unitId) {
            foreach ($assignmentsByArticle[$unitArticles[$unitId]] as $typeId => $override) {
                $type = $types[$typeId] ?? null;
                if ($type === null || !$type->isActive) {
                    continue;
                }
                $result[$unitId][] = $this->state($unitId, $type, $override, $latest[$unitId][$typeId] ?? null, $releases[$unitId] ?? [], $today, $rental, isset($confirmed[$unitId . '|' . $typeId]));
            }
        }

        return $result;
    }

    /**
     * @param \App\Domain\Inspection\InspectionRelease[] $unitReleases
     * @param array{id: string, until: DateTimeImmutable}|null $rental
     */
    private function state(string $unitId, InspectionType $type, ?int $override, ?\App\Domain\Inspection\Inspection $latest, array $unitReleases, DateTimeImmutable $today, ?array $rental, bool $confirmed): UnitInspectionState
    {
        $interval = $override ?? $type->intervalMonths;
        $gate = InspectionGate::evaluate($type, $latest, $interval, $today, $rental['until'] ?? null);
        $activeRelease = null;
        if ($gate['gate'] !== InspectionGate::NONE) {
            foreach ($unitReleases as $release) {
                if ($release->inspectionTypeId === $type->id && $release->isActive($rental['id'] ?? null, $today, $latest?->createdAt)) {
                    $activeRelease = $release;
                    break;
                }
            }
        }

        return new UnitInspectionState(
            inventoryNumberId: $unitId,
            type: $type,
            intervalMonths: $interval,
            latest: $latest,
            status: InspectionStatus::compute($latest, $interval, $type->dueSoonDays, $today),
            issue: $gate['issue'],
            gate: $gate['gate'],
            activeRelease: $activeRelease,
            confirmed: $confirmed,
        );
    }

    /**
     * Due list over all units with assigned types.
     *
     * @return list<array{inventoryNumberId: string, number: string, articleId: string, articleLabel: string, state: UnitInspectionState}>
     */
    public function overview(DateTimeImmutable $today, ?string $inspectionTypeId = null): array
    {
        $rows = $this->assignments->unitsRequiringInspection($inspectionTypeId);
        if ($rows === []) {
            return [];
        }
        $unitIds = array_values(array_unique(array_column($rows, 'inventoryNumberId')));
        $latest = $this->inspections->latestByUnits($unitIds);
        $releases = $this->releases->forUnits($unitIds);
        $types = $this->typesById();
        $result = [];
        foreach ($rows as $row) {
            $type = $types[$row['inspectionTypeId']] ?? null;
            if ($type === null) {
                continue;
            }
            $unitId = $row['inventoryNumberId'];
            $result[] = [
                'inventoryNumberId' => $unitId,
                'number' => $row['number'],
                'articleId' => $row['articleId'],
                'articleLabel' => $row['articleLabel'],
                'state' => $this->state($unitId, $type, $row['intervalOverride'], $latest[$unitId][$type->id] ?? null, $releases[$unitId] ?? [], $today, null, false),
            ];
        }

        return $result;
    }
}
