<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers\Api;

use App\Application\Command\CommandBus;
use App\Application\Invoice\Command\CreateInvoiceFromRental;
use App\Application\Invoice\Query\GetInvoice;
use App\Application\MinuteProgram\Query\GetMinuteProgramDetail;
use App\Application\MinuteProgram\Query\ListMinuteProgramsForRental;
use App\Application\Query\QueryBus;
use App\Application\Inspection\RentalInspectionGate;
use App\Application\Rental\Command\AddRentalItem;
use App\Application\Rental\Command\ConfirmRentalItemAccessories;
use App\Application\Rental\Command\ConfirmRentalItemPreIssueChecks;
use App\Application\Rental\Command\CreateRental;
use App\Application\Rental\Command\DeleteRental;
use App\Application\Rental\Command\DeleteRentalItem;
use App\Application\Rental\Command\EmailPackingListPdf;
use App\Application\Rental\Command\IssueRentalItem;
use App\Application\Rental\Command\ReturnRentalItem;
use App\Application\Rental\Command\UndoReturnRentalItem;
use App\Application\Rental\Command\UnissueRentalItem;
use App\Application\Rental\Command\UpdateRental;
use App\Application\Rental\Command\UpdateRentalItem;
use App\Application\Rental\Command\UpdateRentalLogistics;
use App\Application\Rental\Query\GetRental;
use App\Application\Rental\Query\ListRentals;
use App\Application\Rental\Query\ListRentalsInRange;
use App\Application\Rental\Query\RentalDetail;
use App\Application\Settings\Query\GetCompanySettings;
use App\Application\Settings\Query\GetPdfLayoutSettings;
use App\Application\Technician\Query\GetRentalTechnicians;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Rental\RentalIssuedItem;
use App\Domain\Rental\RentalIssuedItemRepositoryInterface;
use App\Domain\Settings\PdfLayout\PdfDocumentType;
use App\Infrastructure\Http\Api\ApiController;
use App\Infrastructure\Http\Api\ApiException;
use App\Infrastructure\Http\Api\ApiRequest;
use App\Infrastructure\Http\Api\ApiResponse;
use App\Infrastructure\Http\Api\CommandFactory;
use App\Infrastructure\Http\Api\Normalizer;
use App\Infrastructure\Pdf\PackingListPdfGenerator;
use App\Shared\Prefix;
use RuntimeException;

/**
 * /api/v1/rentals (Veranstaltungen), /api/v1/rental-items, /api/v1/issued-items,
 * /api/v1/calendar — scopes rentals:read / rentals:write.
 *
 * Issue/return of material (Ausgabe/Rücknahme) uses the same commands as the
 * checklists of the web UI, so all checks apply. The signature of the rental
 * terms, the ID check of the customer and the confirmation of inspection
 * warnings need the person on site and stay in the web UI; until they are
 * done, issuing answers 422 with the reason.
 */
final class RentalApiController extends ApiController
{
    private const ALL = 1_000_000;
    /** Free units listed per planned article in the issue status. */
    private const MAX_AVAILABLE_UNITS = 20;

    public function __construct(
        QueryBus $queries,
        CommandBus $commands,
        private readonly PackingListPdfGenerator $packingListPdf,
        private readonly ?InventoryNumberRepositoryInterface $inventoryNumbers = null,
        private readonly ?RentalIssuedItemRepositoryInterface $issuedItems = null,
        // Routine maintenance (migration 208): notices at return, confirmation at issue.
        private readonly ?\App\Application\RoutineMaintenance\RoutineMaintenanceService $routineMaintenance = null,
        private readonly ?\App\Application\RoutineMaintenance\RoutineMaintenanceIssueGate $routineMaintenanceGate = null,
    ) {
        parent::__construct($queries, $commands);
    }

    public function index(ApiRequest $request): ApiResponse
    {
        $result = $this->ask(new ListRentals(customerId: $request->query('customer_id'), page: 1, pageSize: self::ALL));
        $items = [];
        foreach ($result->items as $entry) {
            $items[] = Normalizer::normalize($entry->rental, ['termsSignatureFile', 'plannedTripsInitialized']) + ['customer' => $this->customerRef($entry->customer)];
        }

        return $this->listResponse($request, $items);
    }

    public function show(ApiRequest $request): ApiResponse
    {
        return ApiResponse::data($this->detail($request->param('id')));
    }

    public function store(ApiRequest $request): ApiResponse
    {
        $id = $this->run(CreateRental::class, $request);

        return $this->created($this->detail((string) $id));
    }

    public function update(ApiRequest $request): ApiResponse
    {
        $id = $request->param('id');
        $detail = $this->load($id);
        $this->run(UpdateRental::class, $request, ['id' => $id], CommandFactory::props($detail->rental));

        return ApiResponse::data($this->detail($id));
    }

    public function destroy(ApiRequest $request): ApiResponse
    {
        $this->load($request->param('id'));
        $this->dispatch(new DeleteRental($request->param('id')));

        return ApiResponse::noContent();
    }

    /** PATCH /rentals/{id}/logistics: pickup/return warehouse, times, transport note. */
    public function updateLogistics(ApiRequest $request): ApiResponse
    {
        $id = $request->param('id');
        $detail = $this->load($id);
        $this->run(UpdateRentalLogistics::class, $request, ['rentalId' => $id], CommandFactory::props($detail->rental));

        return ApiResponse::data($this->detail($id));
    }

    public function addItem(ApiRequest $request): ApiResponse
    {
        $this->load($request->param('id'));
        $this->run(AddRentalItem::class, $request, ['rentalId' => $request->param('id')]);

        return $this->created($this->detail($request->param('id')));
    }

    public function updateItem(ApiRequest $request): ApiResponse
    {
        $this->run(UpdateRentalItem::class, $request, ['id' => $request->param('id')]);

        return ApiResponse::noContent();
    }

    public function deleteItem(ApiRequest $request): ApiResponse
    {
        $this->dispatch(new DeleteRentalItem($request->param('id')));

        return ApiResponse::noContent();
    }

    public function technicians(ApiRequest $request): ApiResponse
    {
        $this->load($request->param('id'));
        $team = $this->ask(new GetRentalTechnicians($request->param('id')));
        $rows = array_map(static fn (array $row) => Normalizer::normalize($row['assignment']) + [
            'user' => Normalizer::normalize($row['user']),
            'trade_names' => $row['tradeNames'],
        ], $team->rows);

        return ApiResponse::json(['data' => $rows, 'meta' => ['trade_ids' => $team->rentalTradeIds]]);
    }

    /** GET /calendar?from=Y-m-d&to=Y-m-d — rentals overlapping the period. */
    public function calendar(ApiRequest $request): ApiResponse
    {
        $from = $this->dateQuery($request, 'from');
        $to = $this->dateQuery($request, 'to', $from->modify('+30 days'));
        if ($to < $from) {
            throw ApiException::badRequest('"to" darf nicht vor "from" liegen.');
        }
        $items = [];
        foreach ($this->ask(new ListRentalsInRange($from->format('Y-m-d'), $to->format('Y-m-d'))) as $entry) {
            $items[] = Normalizer::normalize($entry->rental, ['termsSignatureFile', 'plannedTripsInitialized']) + [
                'customer' => $this->customerRef($entry->customer),
                'material' => $entry->materialLabels,
            ];
        }

        return $this->listResponse($request, $items, ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]);
    }

    public function packingListPdf(ApiRequest $request): ApiResponse
    {
        $detail = $this->load($request->param('id'));
        $pdf = $this->packingListPdf->generate(
            $detail,
            $this->ask(new GetCompanySettings()),
            $this->ask(new GetPdfLayoutSettings(PdfDocumentType::PackingList)),
        );

        return $this->pdfResponse($pdf, 'Packliste-' . ($detail->rental->eventName !== '' ? $detail->rental->eventName : $detail->rental->id) . '.pdf');
    }

    /** POST /rentals/{id}/packing-list/email {recipient_email, note} — scope email:send. */
    public function emailPackingList(ApiRequest $request): ApiResponse
    {
        $this->load($request->param('id'));
        $this->run(EmailPackingListPdf::class, $request, ['rentalId' => $request->param('id')]);

        return ApiResponse::json(['ok' => true]);
    }

    /** POST /rentals/{id}/invoice — creates a draft invoice (scope invoices:write). */
    public function createInvoice(ApiRequest $request): ApiResponse
    {
        $this->load($request->param('id'));
        $invoiceId = $this->dispatch(new CreateInvoiceFromRental($request->param('id')));
        $detail = $this->ask(new GetInvoice((string) $invoiceId));

        return $this->created(Normalizer::normalize($detail->invoice));
    }

    /** GET /rentals/{id}/minute-programs — scope minute_programs:read. */
    public function minutePrograms(ApiRequest $request): ApiResponse
    {
        $this->load($request->param('id'));

        return $this->listResponse($request, Normalizer::list($this->ask(new ListMinuteProgramsForRental($request->param('id')))));
    }

    /** GET /minute-programs/{id} — scope minute_programs:read. */
    public function minuteProgram(ApiRequest $request): ApiResponse
    {
        return ApiResponse::data(Normalizer::normalize($this->ask(new GetMinuteProgramDetail($request->param('id')))));
    }

    // --- Issue and return (Ausgabe / Rücknahme) ------------------------------

    /**
     * GET /rentals/{id}/issue-status: state of the issue/return checklists —
     * prerequisites, per planned article the planned/issued/returned counts,
     * the checks still to confirm and free units, and every issued unit.
     */
    public function issueStatus(ApiRequest $request): ApiResponse
    {
        $detail = $this->load($request->param('id'));
        $issuedHere = [];
        foreach ($detail->issuedItems as $entry) {
            $issuedHere[$entry->inventoryNumber->id] = true;
        }

        $items = [];
        $totals = ['planned' => 0, 'issued' => 0, 'returned' => 0];
        foreach ($detail->items as $entry) {
            $issued = array_values(array_filter($detail->issuedItems, static fn ($i) => $i->article->id === $entry->article->id));
            $returned = count(array_filter($issued, static fn ($i) => $i->issuedItem->returnedAt !== null));
            $planned = $entry->item->issueQuantity();
            $open = max(0, $planned - count($issued));
            $hasAccessories = $entry->accessories !== [];
            $hasPreIssueChecks = $entry->preIssueChecks !== [];
            $items[] = [
                'rental_item_id' => $entry->item->id,
                'article' => ['id' => $entry->article->id, 'name' => $entry->displayName()],
                'planned' => $planned,
                'issued' => count($issued),
                'returned' => $returned,
                'open_to_issue' => $open,
                'open_to_return' => count($issued) - $returned,
                'accessories' => array_map(static fn ($a) => ['quantity' => $a->quantity, 'description' => $a->description], $entry->accessories),
                'accessories_confirmed' => $hasAccessories ? $entry->item->accessoryChecked : null,
                'pre_issue_checks' => array_map(static fn ($c) => $c->description, $entry->preIssueChecks),
                'pre_issue_checks_confirmed' => $hasPreIssueChecks ? $entry->item->preIssueChecksConfirmed : null,
                'available_units' => $open > 0 ? $this->freeUnits($entry->article->id, $issuedHere) : [],
            ];
            $totals['planned'] += $planned;
            $totals['issued'] += count($issued);
            $totals['returned'] += $returned;
        }

        $termsSigned = $detail->rental->termsSignedAt !== null;
        $idChecked = $detail->customer->idCheckedAt !== null;

        return ApiResponse::data([
            'rental_id' => $detail->rental->id,
            'event_name' => $detail->rental->eventName,
            'start_date' => $detail->rental->startDate->format('Y-m-d'),
            'end_date' => $detail->rental->endDate->format('Y-m-d'),
            'customer' => $this->customerRef($detail->customer),
            'terms_signed_at' => $detail->rental->termsSignedAt?->format(DATE_ATOM),
            'customer_id_checked_at' => $detail->customer->idCheckedAt?->format(DATE_ATOM),
            'ready_to_issue' => $termsSigned && $idChecked,
            'totals' => $totals,
            'items' => $items,
            'issued_items' => array_map(fn ($entry) => $this->issuedItemData($entry->issuedItem, $entry->inventoryNumber->number, $entry->article->id, $entry->displayName()), $detail->issuedItems),
        ]);
    }

    /**
     * POST /rentals/{id}/issued-items {inventory_number_id | number}: records
     * that a unit was handed out (Ausgabe-Checkliste).
     */
    public function issueUnit(ApiRequest $request): ApiResponse
    {
        $rentalId = $request->param('id');
        $rentalDetail = $this->load($rentalId);
        $unitId = $this->unitId($request);
        // Routine maintenance (migration 208): confirm a due maintenance (policy "warn") for this rental first.
        if ($this->routineMaintenanceGate !== null && RoutineMaintenanceApiController::truthy($request->input('confirm_routine_maintenance', false))) {
            $unit = $this->inventoryNumbers?->findById($unitId);
            if ($unit !== null) {
                $this->routineMaintenanceGate->confirm($rentalDetail->rental, [$unit], $request->token->userId);
            }
        }
        try {
            $issuedId = (string) $this->dispatch(new IssueRentalItem($rentalId, $unitId));
        } catch (ValidationException $e) {
            // The inspection gate adds the unit id for the dialog of the web UI.
            $errors = $e->errors();
            unset($errors[RentalInspectionGate::UNIT_ERROR_KEY]);
            throw new ValidationException($errors);
        }

        return $this->created($this->issuedItemResource($issuedId));
    }

    /** DELETE /issued-items/{id}: removes a wrongly recorded issue (unit not handed out). */
    public function unissueUnit(ApiRequest $request): ApiResponse
    {
        $issued = $this->issuedItemOrFail($request->param('id'));
        if ($issued->returnedAt !== null) {
            throw new ApiException(409, 'Die Einheit ist bereits zurückgegeben; zuerst die Rückgabe rückgängig machen.');
        }
        $this->dispatch(new UnissueRentalItem($issued->id));

        return ApiResponse::noContent();
    }

    /** POST /rental-items/{id}/confirm-accessories: accessories of the item checked for completeness. */
    public function confirmAccessories(ApiRequest $request): ApiResponse
    {
        $this->dispatch(new ConfirmRentalItemAccessories($request->param('id')));

        return ApiResponse::json(['ok' => true]);
    }

    /** POST /rental-items/{id}/confirm-pre-issue-checks: pre-issue checks of the item done. */
    public function confirmPreIssueChecks(ApiRequest $request): ApiResponse
    {
        $this->dispatch(new ConfirmRentalItemPreIssueChecks($request->param('id')));

        return ApiResponse::json(['ok' => true]);
    }

    /**
     * POST /rentals/{id}/returns {issued_item_id | number, function_test_passed}:
     * records the return of an issued unit (Rückgabe-Checkliste). A failed
     * function test reports a damage (optional damage_description) and opens
     * an RMA for the unit unless create_rma is false. Missing accessories
     * (migration 209): "accessories" lists the returned pieces per accessory
     * line; missing ones become damages with the replacement value.
     */
    public function returnUnit(ApiRequest $request): ApiResponse
    {
        $rentalId = $request->param('id');
        $this->load($rentalId);
        $issuedItemId = trim((string) $request->input('issued_item_id', ''));
        if ($issuedItemId !== '') {
            $issued = $this->issuedItemOrFail($issuedItemId);
            if ($issued->rentalId !== $rentalId) {
                throw new ValidationException(['issuedItemId' => 'Dieser Ausgabe-Eintrag gehört nicht zu dieser Veranstaltung.']);
            }
        } else {
            $unitId = $this->unitId($request);
            $issued = $this->issuedItems()->findActiveByRentalAndInventoryNumber($rentalId, $unitId)
                ?? throw new ValidationException(['number' => 'Diese Inventurnummer ist für diese Veranstaltung nicht als ausgegeben (und noch nicht zurückgegeben) erfasst.']);
        }
        if ($issued->returnedAt !== null) {
            throw new ApiException(409, 'Die Einheit ist bereits als zurückgegeben erfasst.');
        }
        $passed = $request->input('function_test_passed', true);
        $passed = !in_array($passed, [false, 0, '0', 'false', 'no', 'nein'], true);
        // A failed test keeps opening an RMA (external repair) as before;
        // with the damage module (migration 192) it also reports a damage.
        $createRma = !in_array($request->input('create_rma', true), [false, 0, '0', 'false', 'no', 'nein'], true);
        $description = $request->input('damage_description');
        $accessoryRmaKind = $request->input('accessories_rma_kind');
        $damageId = $this->dispatch(new ReturnRentalItem(
            $issued->id,
            $passed,
            damageDescription: is_string($description) ? $description : null,
            rmaKind: $createRma ? 'extern' : null,
            // Routine maintenance (migration 208): hour counter readings at return.
            counterReadings: RoutineMaintenanceApiController::readingInput($request->input('counter_readings')),
            confirmImplausibleReadings: RoutineMaintenanceApiController::truthy($request->input('confirm_implausible_readings', false)),
            accessoryReturns: self::accessoryInput($request->input('accessories')),
            accessoryProvisional: RoutineMaintenanceApiController::truthy($request->input('accessories_provisional', true)),
            accessoryBlockUnit: RoutineMaintenanceApiController::truthy($request->input('accessories_block_unit', false)),
            accessoryRmaKind: is_string($accessoryRmaKind) && $accessoryRmaKind !== '' ? $accessoryRmaKind : null,
        ));
        $accessoryDamageIds = array_values(array_map(
            static fn ($d) => $d->id,
            array_filter(
                \App\Infrastructure\Http\DamageLookup::forRental($rentalId),
                static fn ($d) => $d->issuedItemId === $issued->id && $d->isAccessoryDamage() && $d->status->isOpen(),
            ),
        ));

        return ApiResponse::data($this->issuedItemResource($issued->id) + [
            'rma_created' => !$passed && $createRma,
            'damage_id' => is_string($damageId) ? $damageId : null,
            'accessory_damage_ids' => $accessoryDamageIds,
            'maintenance_notices' => $this->routineMaintenance?->pullNotices() ?? [],
        ]);
    }

    /**
     * Missing accessories (migration 209): [{accessory_id, returned, replacement_value?}]
     * to the input of ReturnRentalItem.
     *
     * @return array<string, array{returned: string, unit_value: string}>
     */
    private static function accessoryInput(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $input = [];
        foreach ($raw as $row) {
            if (!is_array($row) || !is_string($row['accessory_id'] ?? null) || !is_scalar($row['returned'] ?? null)) {
                throw new ValidationException(['accessories' => 'Jeder Eintrag braucht accessory_id und returned.']);
            }
            $value = $row['replacement_value'] ?? null;
            $input[$row['accessory_id']] = [
                'returned' => (string) $row['returned'],
                'unit_value' => is_scalar($value) ? (string) $value : '',
            ];
        }

        return $input;
    }

    /** POST /issued-items/{id}/undo-return: the unit counts as issued again. */
    public function undoReturn(ApiRequest $request): ApiResponse
    {
        $issued = $this->issuedItemOrFail($request->param('id'));
        if ($issued->returnedAt === null) {
            throw new ApiException(409, 'Die Einheit ist nicht als zurückgegeben erfasst.');
        }
        $this->dispatch(new UndoReturnRentalItem($issued->id));

        return ApiResponse::data($this->issuedItemResource($issued->id));
    }

    /** Id of the unit from inventory_number_id or the number on the label. */
    private function unitId(ApiRequest $request): string
    {
        $id = trim((string) $request->input('inventory_number_id', ''));
        if ($id !== '') {
            return $id;
        }
        $number = trim((string) $request->input('number', ''));
        if ($number === '') {
            throw new ValidationException(['inventoryNumberId' => 'Bitte inventory_number_id oder number angeben.']);
        }

        return $this->inventoryNumbers()->findByNumber(Prefix::normalize($number))->id
            ?? throw new ValidationException(['number' => 'Die Inventurnummer "' . $number . '" wurde nicht gefunden.']);
    }

    /**
     * Active units of the article that are neither issued for this rental nor
     * currently out with another one (inspection blocks are not checked here).
     *
     * @param array<string, true> $issuedHere
     * @return list<array{id: string, number: string}>
     */
    private function freeUnits(string $articleId, array $issuedHere): array
    {
        if ($this->inventoryNumbers === null || $this->issuedItems === null) {
            return [];
        }
        $units = [];
        foreach ($this->inventoryNumbers->findActiveByArticle($articleId) as $unit) {
            if (isset($issuedHere[$unit->id]) || $this->issuedItems->isInventoryNumberIssued($unit->id)) {
                continue;
            }
            $units[] = ['id' => $unit->id, 'number' => $unit->number];
            if (count($units) >= self::MAX_AVAILABLE_UNITS) {
                break;
            }
        }

        return $units;
    }

    private function issuedItemOrFail(string $id): RentalIssuedItem
    {
        return $this->issuedItems()->findById($id) ?? throw ApiException::notFound('Ausgabe-Eintrag "' . $id . '" wurde nicht gefunden.');
    }

    /** @return array<string, mixed> */
    private function issuedItemResource(string $id): array
    {
        $issued = $this->issuedItemOrFail($id);
        $detail = $this->load($issued->rentalId);
        foreach ($detail->issuedItems as $entry) {
            if ($entry->issuedItem->id === $id) {
                return $this->issuedItemData($entry->issuedItem, $entry->inventoryNumber->number, $entry->article->id, $entry->displayName());
            }
        }

        return Normalizer::normalize($issued);
    }

    /** @return array<string, mixed> */
    private function issuedItemData(RentalIssuedItem $issued, string $number, string $articleId, string $articleName): array
    {
        return [
            'id' => $issued->id,
            'rental_id' => $issued->rentalId,
            'inventory_number' => ['id' => $issued->inventoryNumberId, 'number' => $number],
            'article' => ['id' => $articleId, 'name' => $articleName],
            'issued_at' => $issued->issuedAt->format(DATE_ATOM),
            'returned_at' => $issued->returnedAt?->format(DATE_ATOM),
            'function_test_passed' => $issued->functionTestPassed,
        ];
    }

    private function inventoryNumbers(): InventoryNumberRepositoryInterface
    {
        return $this->inventoryNumbers ?? throw new RuntimeException('Inventory number repository is not configured.');
    }

    private function issuedItems(): RentalIssuedItemRepositoryInterface
    {
        return $this->issuedItems ?? throw new RuntimeException('Issued item repository is not configured.');
    }

    private function load(string $id): RentalDetail
    {
        return $this->ask(new GetRental($id));
    }

    /** @return array<string, mixed> */
    private function detail(string $id): array
    {
        $detail = $this->load($id);

        return Normalizer::normalize($detail->rental, ['termsSignatureFile', 'plannedTripsInitialized']) + [
            'customer' => $this->customerRef($detail->customer),
            'items' => array_map(static fn ($entry) => Normalizer::normalize($entry->item) + [
                'article' => ['id' => $entry->article->id, 'name' => $entry->article->name],
                'issued_count' => $entry->issuedCount,
            ], $detail->items),
            'issued_items' => array_map(static fn ($entry) => Normalizer::normalize($entry->issuedItem) + [
                'inventory_number' => ['id' => $entry->inventoryNumber->id, 'number' => $entry->inventoryNumber->number],
                'article' => ['id' => $entry->article->id, 'name' => $entry->article->name],
            ], $detail->issuedItems),
        ];
    }

    /** @return array<string, mixed> */
    private function customerRef(object $customer): array
    {
        return [
            'id' => $customer->id,
            'customer_number' => $customer->customerNumber,
            'display_name' => $customer->displayName(),
        ];
    }
}
