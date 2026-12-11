<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Command\CommandBus;
use App\Application\InventoryCount\Command\CancelInventoryCount;
use App\Application\InventoryCount\Command\CloseInventoryCount;
use App\Application\InventoryCount\Command\InventoryResolutionResult;
use App\Application\InventoryCount\Command\InventoryScanResult;
use App\Application\InventoryCount\Command\RecordInventoryScans;
use App\Application\InventoryCount\Command\ResolveInventoryCountItems;
use App\Application\InventoryCount\Command\StartInventoryCount;
use App\Application\InventoryCount\Command\UpdateInventoryCountSettings;
use App\Application\InventoryCount\InventoryCountActor;
use App\Application\InventoryCount\Query\GetInventoryCount;
use App\Application\InventoryCount\Query\GetInventoryScanSheet;
use App\Application\InventoryCount\Query\GetNotSeenUnits;
use App\Application\InventoryCount\Query\InventoryCountDetail;
use App\Application\InventoryCount\Query\InventoryScanSheet;
use App\Application\InventoryCount\Query\ListInventoryCounts;
use App\Application\Query\QueryBus;
use App\Application\Warehouse\Query\ListWarehouses;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryCount\InventoryCountRepositoryInterface;
use App\Domain\User\Permission;
use App\Infrastructure\Csv\InventoryCountCsvExporter;
use App\Infrastructure\Http\Auth\CurrentUser;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Pagination;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;

/**
 * Inventory counts (migration 201): start a count per warehouse, scan on
 * the phone (PWA, camera or hand scanner, offline queue), reconcile, close
 * and act on the result (write off as lost, relocate, reinstate).
 */
final class InventoryCountController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly InventoryCountRepositoryInterface $counts,
        private readonly InventoryCountCsvExporter $csv,
    ) {
    }

    public function index(Request $request): void
    {
        $status = $request->query('status');
        $status = in_array($status, ['offen', 'abgeschlossen', 'abgebrochen'], true) ? $status : null;
        $page = Pagination::page($request);
        $result = $this->queries->ask(new ListInventoryCounts($status, $page, 25));

        echo View::page('inventory-counts/index', [
            'counts' => $result->items,
            'status' => $status,
            'page' => $result->page,
            'pageSize' => $result->pageSize,
            'totalCount' => $result->totalCount,
            'totalPages' => $result->totalPages(),
            'paginationBaseUrl' => '/inventuren',
            'paginationQuery' => array_filter(['status' => $status ?? '']),
            'warehouses' => $this->queries->ask(new ListWarehouses())->items,
            'defaultMonths' => $this->counts->defaultNotSeenMonths(),
            'isAdmin' => CurrentUser::get()?->has(Permission::Administration) ?? false,
            'errors' => [],
        ], activeNav: 'inventory_counts', title: 'Inventur');
    }

    public function store(Request $request): void
    {
        try {
            $id = $this->commands->dispatch(new StartInventoryCount(
                (string) $request->input('warehouse_id', ''),
                $request->input('not_seen_months'),
                $request->input('note'),
                $this->actor(),
            ));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
            Response::redirect('/inventuren');

            return;
        }
        Flash::success('Die Inventur wurde gestartet.');
        Response::redirect('/inventuren/' . (is_string($id) ? $id : '') . '/erfassen');
    }

    public function show(Request $request): void
    {
        $detail = $this->detail($request);
        if ($detail === null) {
            return;
        }

        echo View::page('inventory-counts/show', [
            'detail' => $detail,
            'canRetire' => $this->canRetire(),
        ], activeNav: 'inventory_counts', title: 'Inventur ' . $detail->count->warehouseName);
    }

    public function scan(Request $request): void
    {
        try {
            $sheet = $this->queries->ask(new GetInventoryScanSheet($request->param('id')));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        assert($sheet instanceof InventoryScanSheet);
        if (!$sheet->count->isOpen()) {
            Flash::error('Die Inventur ist ' . mb_strtolower($sheet->count->status->label()) . ' – es kann nicht mehr erfasst werden.');
            Response::redirect('/inventuren/' . $sheet->count->id);

            return;
        }

        echo View::page('inventory-counts/scan', ['sheet' => $sheet], activeNav: 'inventory_counts', title: 'Erfassen: ' . $sheet->count->warehouseName);
    }

    /** JSON endpoint of the scan page; accepts the whole offline queue at once. */
    public function recordScans(Request $request): void
    {
        $raw = json_decode((string) $request->input('scans', '[]'), true);
        if (!is_array($raw)) {
            Response::json(['error' => 'Ungültige Daten.'], 400);

            return;
        }
        $scans = [];
        foreach ($raw as $entry) {
            if (is_array($entry) && isset($entry['code']) && is_scalar($entry['code'])) {
                $scans[] = [
                    'code' => (string) $entry['code'],
                    'client_id' => isset($entry['client_id']) && is_string($entry['client_id']) ? $entry['client_id'] : null,
                    'scanned_at' => isset($entry['scanned_at']) && is_string($entry['scanned_at']) ? $entry['scanned_at'] : null,
                ];
            }
        }

        try {
            $results = $this->commands->dispatch(new RecordInventoryScans($request->param('id'), $scans, $this->actor()));
        } catch (NotFoundException $e) {
            Response::json(['error' => $e->getMessage()], 404);

            return;
        } catch (ValidationException $e) {
            // 409: the count is no longer open (queued scans after closing) — the client shows the message and keeps the queue.
            Response::json(['error' => implode(' ', $e->errors()), 'closed' => true], 409);

            return;
        }

        Response::json(['results' => array_map(static fn (InventoryScanResult $r) => $r->toArray(), $results)]);
    }

    /** Units scanned so far (polled by the scan page so several people can count at once). */
    public function state(Request $request): void
    {
        try {
            $sheet = $this->queries->ask(new GetInventoryScanSheet($request->param('id')));
        } catch (NotFoundException $e) {
            Response::json(['error' => $e->getMessage()], 404);

            return;
        }
        assert($sheet instanceof InventoryScanSheet);

        Response::json([
            'status' => $sheet->count->status->value,
            'scanned' => (object) $sheet->scanned,
            'unknown_count' => $sheet->unknownCount,
        ]);
    }

    public function close(Request $request): void
    {
        $this->finish($request, new CloseInventoryCount($request->param('id'), $this->actor()), 'Die Inventur wurde abgeschlossen.');
    }

    public function cancel(Request $request): void
    {
        $this->finish($request, new CancelInventoryCount($request->param('id'), $this->actor()), 'Die Inventur wurde abgebrochen.');
    }

    public function resolve(Request $request): void
    {
        $id = $request->param('id');
        $action = (string) $request->input('action', '');
        if (in_array($action, [ResolveInventoryCountItems::ACTION_WRITE_OFF, ResolveInventoryCountItems::ACTION_REINSTATE], true) && !$this->canRetire()) {
            http_response_code(403);
            echo View::page('errors/403', [], title: 'Keine Berechtigung');

            return;
        }

        try {
            $result = $this->commands->dispatch(new ResolveInventoryCountItems(
                $id,
                $action,
                $request->inputArray('item_ids'),
                $this->actor(),
                $request->input('write_off_date'),
                $request->input('write_off_reason'),
            ));
            assert($result instanceof InventoryResolutionResult);
            if ($result->done > 0) {
                Flash::success(match ($action) {
                    ResolveInventoryCountItems::ACTION_WRITE_OFF => $result->done . ' Exemplar(e) als verloren ausgebucht.',
                    ResolveInventoryCountItems::ACTION_RELOCATE => $result->done . ' Exemplar(e) diesem Lager zugeordnet.',
                    default => 'Ausmusterung von ' . $result->done . ' Exemplar(en) storniert.',
                });
            }
            if ($result->errors !== []) {
                Flash::error('Nicht möglich: ' . implode(' ', $result->errors));
            }
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect('/inventuren/' . $id);
    }

    public function exportCsv(Request $request): void
    {
        $detail = $this->detail($request);
        if ($detail === null) {
            return;
        }
        $name = 'inventur-' . preg_replace('/[^a-z0-9]+/i', '-', $detail->count->warehouseName) . '-' . $detail->count->startedAt->format('Y-m-d') . '.csv';
        Response::download($this->csv->generate($detail), $name, 'text/csv; charset=utf-8');
    }

    public function printView(Request $request): void
    {
        $detail = $this->detail($request);
        if ($detail === null) {
            return;
        }
        echo View::render('inventory-counts/print', ['detail' => $detail]);
    }

    public function notSeen(Request $request): void
    {
        $months = $request->query('monate');
        $months = $months !== null && preg_match('/^\d{1,3}$/', $months) === 1 && (int) $months >= 1 && (int) $months <= 120 ? (int) $months : null;
        $warehouseId = $request->query('lager');
        $report = $this->queries->ask(new GetNotSeenUnits($months, $warehouseId !== null && $warehouseId !== 'alle' ? $warehouseId : null));

        echo View::page('inventory-counts/not-seen', [
            'report' => $report,
            'warehouses' => $this->queries->ask(new ListWarehouses())->items,
            'warehouseFilter' => $warehouseId ?? 'alle',
        ], activeNav: 'inventory_counts', title: 'Lange nicht gesehen');
    }

    public function saveSettings(Request $request): void
    {
        try {
            $this->commands->dispatch(new UpdateInventoryCountSettings($request->input('default_not_seen_months')));
            Flash::success('Die Vorgabe wurde gespeichert.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        }
        Response::redirect('/inventuren');
    }

    private function finish(Request $request, CloseInventoryCount|CancelInventoryCount $command, string $message): void
    {
        try {
            $this->commands->dispatch($command);
            Flash::success($message);
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect('/inventuren/' . $request->param('id'));
    }

    private function detail(Request $request): ?InventoryCountDetail
    {
        try {
            return $this->queries->ask(new GetInventoryCount($request->param('id')));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return null;
        }
    }

    /** Writing off and reinstating need the retirement rights, like retiring a unit by hand. */
    private function canRetire(): bool
    {
        $user = CurrentUser::get();

        return $user !== null && ($user->has(Permission::Artikelverwaltung) || $user->has(Permission::KautionenSchaeden));
    }

    private function actor(): InventoryCountActor
    {
        $user = CurrentUser::get();

        return new InventoryCountActor($user?->id, $user?->displayName());
    }
}
