<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Query;

use App\Application\Common\PaginatedResult;
use App\Application\InventoryCount\InventoryCountReconciler;
use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\InventoryCount\InventoryCountReadModelInterface;
use App\Domain\InventoryCount\InventoryCountRepositoryInterface;
use App\Domain\InventoryCount\InventoryCountStatus;
use App\Domain\InventoryCount\InventoryReconciliation;
use DateTimeImmutable;

final class InventoryCountQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private readonly InventoryCountRepositoryInterface $counts,
        private readonly InventoryCountReadModelInterface $units,
        private readonly InventoryCountReconciler $reconciler,
    ) {
    }

    public function handle(QueryInterface $query): mixed
    {
        return match (true) {
            $query instanceof ListInventoryCounts => $this->list($query),
            $query instanceof GetInventoryCount => $this->detail($query->id),
            $query instanceof GetInventoryScanSheet => $this->scanSheet($query->id),
            $query instanceof GetNotSeenUnits => $this->notSeen($query),
            default => throw new \LogicException('Unbekannte Anfrage ' . $query::class),
        };
    }

    /** @return PaginatedResult<\App\Domain\InventoryCount\InventoryCount> */
    private function list(ListInventoryCounts $query): PaginatedResult
    {
        $status = $query->status !== null ? InventoryCountStatus::tryFrom($query->status) : null;
        $total = $this->counts->countAll($status);
        $items = $this->counts->findAll($status, $query->pageSize, PaginatedResult::offsetFor($query->page, $query->pageSize));

        return new PaginatedResult($items, $total, $query->page, $query->pageSize);
    }

    private function detail(string $id): InventoryCountDetail
    {
        $count = $this->counts->findById($id) ?? throw new NotFoundException('Inventur wurde nicht gefunden.');
        $scans = $this->counts->findScans($count->id);
        $names = array_values(array_unique(array_filter(array_map(static fn ($s) => $s->userName, $scans))));
        $live = $count->isOpen();
        $items = match ($count->status) {
            InventoryCountStatus::Offen => $this->reconciler->reconcile($count),
            InventoryCountStatus::Abgeschlossen => $this->counts->findItems($count->id),
            InventoryCountStatus::Abgebrochen => [],
        };

        return new InventoryCountDetail($count, $items, count($scans), $names, $live);
    }

    private function scanSheet(string $id): InventoryScanSheet
    {
        $count = $this->counts->findById($id) ?? throw new NotFoundException('Inventur wurde nicht gefunden.');
        $unitIds = [];
        $unknown = [];
        foreach ($this->counts->findScans($count->id) as $scan) {
            if ($scan->inventoryNumberId !== null) {
                $unitIds[$scan->inventoryNumberId] = true;
            } else {
                $unknown[$scan->code] = true;
            }
        }
        $scanned = [];
        foreach ($this->units->unitsByIds(array_keys($unitIds)) as $unit) {
            $scanned[$unit->id] = InventoryReconciliation::categorizeScanned($count, $unit)->value;
        }
        $expected = $count->warehouseId !== null ? $this->units->expectedUnits($count->warehouseId) : [];

        return new InventoryScanSheet($count, $expected, $scanned, count($unknown));
    }

    /** @return array{months: int, cutoff: DateTimeImmutable, units: \App\Domain\InventoryCount\InventoryUnitSnapshot[]} */
    private function notSeen(GetNotSeenUnits $query): array
    {
        $months = $query->months ?? $this->counts->defaultNotSeenMonths();
        $cutoff = (new DateTimeImmutable('today'))->modify('-' . $months . ' months');

        return ['months' => $months, 'cutoff' => $cutoff, 'units' => $this->units->notSeenSince($cutoff, $query->warehouseId)];
    }
}
