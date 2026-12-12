<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Article\Query\ListArticles;
use App\Application\Manufacturer\Query\ListManufacturers;
use App\Application\Command\CommandBus;
use App\Application\Customer\Query\ListCustomers;
use App\Application\Invoice\Command\CreateInvoiceFromRental;
use App\Application\MinuteProgram\Query\ListMinuteProgramsForRental;
use App\Application\NoticeDocument\Query\GetNoticeDocumentsForArticleIds;
use App\Application\Query\QueryBus;
use App\Application\Rental\Command\SendNoticeDocumentsToCustomer;
use App\Application\Rental\Command\AddRentalItem;
use App\Application\Rental\Command\ConfirmCustomerIdChecked;
use App\Application\Rental\Command\ConfirmRentalItemAccessories;
use App\Application\Rental\Command\ConfirmRentalItemPreIssueChecks;
use App\Application\Rental\Command\CreateRental;
use App\Application\Rental\Command\DeleteRental;
use App\Application\Rental\Command\DeleteRentalItem;
use App\Application\Rental\Command\EmailPackingListPdf;
use App\Application\Rental\Command\EmailRentalCustomerChecklist;
use App\Application\Rental\Command\IssueRentalCustomerChecklistToken;
use App\Application\Rental\Command\IssueRentalItem;
use App\Application\Rental\Command\ReturnRentalItem;
use App\Application\Rental\Command\SignRentalTerms;
use App\Application\Rental\Command\UndoReturnRentalItem;
use App\Application\Rental\Command\UnissueRentalItem;
use App\Application\Rental\Command\UpdateRental;
use App\Application\Rental\Command\UpdateRentalItem;
use App\Application\Rental\Command\UpdateRentalLogistics;
use App\Application\Rental\Query\GetRental;
use App\Application\Rental\Query\ListRentals;
use App\Application\Rental\RentalCustomerChecklistUrlBuilder;
use App\Application\Settings\Query\GetCompanySettings;
use App\Application\Vehicle\Command\AssignRentalVehicleLoad;
use App\Application\Vehicle\Command\RemoveRentalVehicleLoad;
use App\Application\Vehicle\Command\RemoveRentalVehicleTow;
use App\Application\Vehicle\Command\SetRentalVehicleTow;
use App\Application\Vehicle\Query\GetRentalLoadingList;
use App\Application\Venue\Query\GetVenuesNeedDistributorFlags;
use App\Application\Voucher\Command\RedeemVoucherForRental;
use App\Application\Voucher\Command\RemoveVoucherRedemption;
use App\Application\Voucher\Query\GetVoucher;
use App\Application\Warehouse\Query\ListWarehouses;
use App\Domain\Article\ArticleDisplayName;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Rental\Rental;
use App\Domain\Rental\RentalCustomerChecklistTokenRepositoryInterface;
use App\Domain\Rental\RentalIssuedItemRepositoryInterface;
use App\Domain\Settings\LegalSettingsRepositoryInterface;
use App\Domain\Venue\VenueRepositoryInterface;
use App\Domain\Voucher\VoucherRedemptionRepositoryInterface;
use App\Domain\Warehouse\WarehouseRepositoryInterface;
use App\Infrastructure\Http\Auth\CurrentUser;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Pagination;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;
use function App\Infrastructure\Http\t;
use App\Infrastructure\Mail\MailerException;
use App\Infrastructure\Pdf\PackingListPdfGenerator;
use App\Shared\Prefix;

final class RentalController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly RentalIssuedItemRepositoryInterface $issuedItems,
        private readonly VenueRepositoryInterface $venues,
        private readonly WarehouseRepositoryInterface $warehouses,
        private readonly PackingListPdfGenerator $packingListPdfGenerator,
        private readonly RentalCustomerChecklistTokenRepositoryInterface $customerChecklistTokens,
        private readonly RentalCustomerChecklistUrlBuilder $customerChecklistUrlBuilder,
        private readonly VoucherRedemptionRepositoryInterface $voucherRedemptions,
        private readonly LegalSettingsRepositoryInterface $legalSettings,
        private readonly \App\Domain\Rental\RentalRepositoryInterface $rentals,
        // Bundles (Migration 107): gebuchte Bundles anzeigen/entfernen.
        private readonly ?\App\Domain\Rental\RentalBundleRepositoryInterface $rentalBundles = null,
        private readonly ?\App\Application\Article\Query\BundleComponentResolver $bundleResolver = null,
        private readonly ?\App\Application\Rental\RentalBundlePlanner $bundlePlanner = null,
        // Sets (Migration 113)
        private readonly ?\App\Domain\Rental\RentalSetBookingRepositoryInterface $setBookings = null,
        // Racks (Migration 115): fest zugeordnete Racks gehen bei Ausgabe mit.
        private readonly ?\App\Domain\Rack\RackRepositoryInterface $racks = null,
        // Stromverteiler mit Schmelzsicherungen: Hinweis auf Ersatzsicherungen (Migration 129).
        private readonly ?\App\Domain\PowerDistributor\PowerDistributorRepositoryInterface $powerDistributors = null,
        // Stromanschlüsse des Veranstaltungsorts: Hinweis bei Neozed/Diazed (Migration 129).
        private readonly ?\App\Domain\Venue\VenuePowerConnectionRepositoryInterface $venuePowerConnections = null,
        // Betriebsurlaub / exklusive Veranstaltungen (Migration 130)
        private readonly ?\App\Application\Rental\RentalScheduleRules $schedule = null,
        // Techniker (Migration 134): Zugriff nur auf zugeordnete Veranstaltungen.
        private readonly ?\App\Domain\Technician\RentalTechnicianRepositoryInterface $rentalTechnicians = null,
        // Planned trips and driver's logbook (migrations 184/186): kilometres planned vs. driven.
        private readonly ?\App\Application\PlannedTrip\PlannedTripService $plannedTrips = null,
        private readonly ?\App\Domain\Logbook\LogbookEntryRepositoryInterface $logbookEntries = null,
        // Inspections at issue (migration 190)
        private readonly ?\App\Application\Inspection\RentalInspectionGate $inspectionGate = null,
        // Subrentals (migration 199): shortage assistant and overbooking warnings.
        private readonly ?\App\Application\Subrental\RentalShortageService $shortages = null,
        // Routine maintenance (migration 208): due maintenances at issue, notices at return.
        private readonly ?\App\Application\RoutineMaintenance\RoutineMaintenanceService $routineMaintenance = null,
        private readonly ?\App\Application\RoutineMaintenance\RoutineMaintenanceIssueGate $routineMaintenanceGate = null,
    ) {
    }

    /**
     * Data of the subrental boxes on the event page (migration 199): linked
     * subrentals, shortages, deadline warnings, direct billed material and
     * (administrators only) the calculation.
     *
     * @return array<string, mixed>|null
     */
    private function subrentalBox(\App\Domain\Rental\Rental $rental): ?array
    {
        if ($this->shortages === null || !\App\Infrastructure\Http\SubrentalLookup::isAvailable()) {
            return null;
        }
        $user = CurrentUser::get();
        $canManage = $user?->has(\App\Domain\User\Permission::Fremdanmietungen) ?? false;
        $isAdmin = $user?->has(\App\Domain\User\Permission::Administration) ?? false;

        return [
            'entries' => $this->queries->ask(new \App\Application\Subrental\Query\ListSubrentalsForRental($rental->id)),
            'shortages' => $this->shortages->shortagesForRental($rental),
            'warnings' => \App\Infrastructure\Http\SubrentalLookup::deadlineWarnings($rental),
            'directBilled' => \App\Infrastructure\Http\SubrentalLookup::directBilledMaterial($rental->id),
            'calculation' => $isAdmin ? $this->queries->ask(new \App\Application\Subrental\Query\GetRentalCalculation($rental->id)) : null,
            'canManage' => $canManage,
        ];
    }

    /**
     * Work times and extra costs of the event (migration 203): administrators
     * see everything, a confirmed/assigned technician only their own work
     * time (without rates), everybody else nothing.
     *
     * @return array{inputs: \App\Application\Costing\RentalCostInputs, isAdmin: bool, userId: string}|null
     */
    private function costBox(string $rentalId): ?array
    {
        $user = CurrentUser::get();
        if ($user === null) {
            return null;
        }
        try {
            $inputs = $this->queries->ask(new \App\Application\Costing\Query\GetRentalCostInputs($rentalId));
        } catch (\Throwable $e) {
            error_log('[Materialverleih] Arbeitszeiten konnten nicht geladen werden: ' . $e->getMessage());

            return null;
        }
        $isAdmin = $user->isAdministrator();
        if (!$isAdmin && !$inputs->isTechnician($user->id)) {
            return null;
        }

        return ['inputs' => $inputs, 'isAdmin' => $isAdmin, 'userId' => $user->id];
    }

    /**
     * Overbooking is allowed (migration 199), but after adding or changing a
     * position the user gets a clear warning if the article is short in the
     * event period, even counting subrented material.
     *
     * @param string[]|null $articleIds articles to check; null = all of the event.
     *                                  Bundles/sets resolve to components, then all are checked.
     */
    private function warnAboutShortages(string $rentalId, ?array $articleIds = null): void
    {
        if ($this->shortages === null) {
            return;
        }
        $rental = $this->rentals->findById($rentalId);
        if ($rental === null) {
            return;
        }
        $all = $this->shortages->forRental($rental);
        if ($articleIds !== null) {
            $planned = array_map(static fn ($s) => $s->articleId, $all);
            if (array_intersect($articleIds, $planned) !== [] && array_diff($articleIds, $planned) === []) {
                $all = array_filter($all, static fn ($s) => in_array($s->articleId, $articleIds, true));
            }
        }
        $messages = [];
        foreach ($all as $shortage) {
            if ($shortage->isShort()) {
                $messages[] = sprintf(
                    '%s: %d eingeplant, im Zeitraum verfügbar %d (eigener Bestand %d%s, anderweitig verplant %d), es fehlen %d.',
                    $shortage->articleName,
                    $shortage->planned,
                    max(0, $shortage->available),
                    $shortage->own,
                    $shortage->foreign > 0 ? ', fremd ' . $shortage->foreign : '',
                    $shortage->reservedByOthers,
                    $shortage->shortage(),
                );
            }
        }
        if ($messages !== []) {
            Flash::appendError('Überbuchung: ' . implode(' ', $messages) . ' Fehlmengen lassen sich auf der Veranstaltung per Fremdanmietung decken.');
        }
    }

    /** Issues foreign (subrented) material of one article on the issue checklist. */
    public function issueSubrentalMaterial(Request $request): void
    {
        $rentalId = $request->param('id');
        if (!$this->technicianMayAccess($rentalId)) {
            return;
        }
        try {
            $this->commands->dispatch(new \App\Application\Subrental\Command\IssueSubrentalMaterial(
                $rentalId,
                $request->input('article_id', '') ?? '',
                $request->input('quantity', '') ?? '',
                $request->input('subrental_item_id', '') ?? '',
            ));
            Flash::success('Das Fremdmaterial wurde ausgegeben.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (ConflictException $e) {
            Flash::error($e->getMessage());
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect('/veranstaltungen/' . $rentalId . '/ausgabe');
    }

    /** Takes back foreign material of one article on the return checklist. */
    public function returnSubrentalMaterial(Request $request): void
    {
        $rentalId = $request->param('id');
        if (!$this->technicianMayAccess($rentalId)) {
            return;
        }
        try {
            $this->commands->dispatch(new \App\Application\Subrental\Command\ReturnSubrentalMaterial(
                $rentalId,
                $request->input('article_id', '') ?? '',
                $request->input('quantity', '') ?? '',
            ));
            Flash::success('Die Rücknahme des Fremdmaterials wurde gebucht.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (ConflictException $e) {
            Flash::error($e->getMessage());
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect('/veranstaltungen/' . $rentalId . '/rueckgabe');
    }

    /** Undoes an issue of foreign material (only while nothing was taken back). */
    public function undoSubrentalIssue(Request $request): void
    {
        try {
            $rentalId = (string) $this->commands->dispatch(new \App\Application\Subrental\Command\UndoSubrentalIssue($request->param('id')));
            Flash::success('Die Ausgabe des Fremdmaterials wurde zurückgenommen.');
            Response::redirect('/veranstaltungen/' . $rentalId . '/ausgabe');
        } catch (ConflictException $e) {
            Flash::error($e->getMessage());
            Response::redirect('/veranstaltungen');
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());
        }
    }

    /**
     * Kilometres planned (planned trips; null for tours, whose plan is the
     * route) and driven (billable logbook trips) of an event.
     *
     * @return array{planned: ?int, plannedMissing: int, driven: int, trips: int, enabled: bool}|null
     */
    private function travelSummary(\App\Domain\Rental\Rental $rental): ?array
    {
        if ($this->plannedTrips === null || $this->logbookEntries === null) {
            return null;
        }
        $entries = $this->logbookEntries->search(new \App\Domain\Logbook\LogbookFilter(rentalId: $rental->id));

        $planned = $rental->isTour ? [] : $this->plannedTrips->forRental($rental);

        return [
            'planned' => $rental->isTour ? null : array_sum(array_map(static fn (\App\Domain\PlannedTrip\PlannedTrip $t) => (int) $t->kilometers(), $planned)),
            'plannedMissing' => count(array_filter($planned, static fn (\App\Domain\PlannedTrip\PlannedTrip $t) => $t->kilometers() === null)),
            'driven' => array_sum(array_map(static fn (\App\Domain\Logbook\LogbookEntry $e) => $e->isBillable() ? $e->distanceKm : 0, $entries)),
            'trips' => count($entries),
            'enabled' => $rental->travelCostsEnabled,
        ];
    }

    /**
     * Für Benutzer, die nur das Recht "Techniker" haben (Migration 134): Zugriff
     * nur auf Veranstaltungen, für die sie angefragt oder eingeplant sind.
     * Gibt false zurück (und hat bereits mit 404 geantwortet), wenn nicht.
     */
    private function technicianMayAccess(string $rentalId): bool
    {
        if (!\App\Domain\Technician\TechnicianAccess::isRestricted(CurrentUser::get())) {
            return true;
        }
        $assignment = $this->rentalTechnicians?->findByRentalAndUser($rentalId, CurrentUser::get()->id);
        if (\App\Domain\Technician\TechnicianAccess::canSeeRental($assignment)) {
            return true;
        }
        Response::notFound('Die Veranstaltung wurde nicht gefunden.');

        return false;
    }

    private function isRestrictedTechnician(): bool
    {
        return \App\Domain\Technician\TechnicianAccess::isRestricted(CurrentUser::get());
    }

    /** Anschlüsse des Veranstaltungsorts mit Schmelzsicherungen (Hinweis: Ersatz vom Veranstaltungsort anfragen). */
    private function venueFuseConnections(?string $venueId): array
    {
        if ($venueId === null || $this->venuePowerConnections === null) {
            return [];
        }

        return array_values(array_filter($this->venuePowerConnections->findByVenue($venueId), static fn ($c) => $c->fuseType->isFuse()));
    }

    /**
     * Stromverteiler mit Neozed-/Diazed-Sicherungen unter den Artikeln der
     * Veranstaltung: Hinweis, Ersatzsicherungen mitzunehmen.
     *
     * @param iterable<object{article: \App\Domain\Article\Article}> $items
     * @return list<array{name: string, fuses: array<string, int>}>
     */
    private function spareFuseHints(iterable $items): array
    {
        if ($this->powerDistributors === null) {
            return [];
        }
        $hints = [];
        $seen = [];
        foreach ($items as $entry) {
            $article = $entry->article;
            if (isset($seen[$article->id])) {
                continue;
            }
            $seen[$article->id] = true;
            $distributor = $this->powerDistributors->findByArticle($article->id);
            if ($distributor !== null && $distributor->hasFuses()) {
                $hints[] = ['name' => $article->name, 'fuses' => $distributor->fuseSummary()];
            }
        }

        return $hints;
    }

    /**
     * Fest zugeordnete Racks (Migration 115) der ausgegebenen und der zur
     * Ausgabe angebotenen Geräte-Exemplare.
     *
     * @param array<string, \App\Domain\InventoryNumber\InventoryNumber[]> $availableByArticle
     * @return array<string, \App\Domain\Rack\FixedRack> Geräte-Exemplar-ID => fest zugeordnetes Rack-Exemplar
     */
    private function fixedRacks(\App\Application\Rental\Query\RentalDetail $detail, array $availableByArticle = []): array
    {
        if ($this->racks === null) {
            return [];
        }
        $ids = array_map(static fn ($issued) => $issued->inventoryNumber->id, $detail->issuedItems);
        foreach ($availableByArticle as $inventoryNumbers) {
            foreach ($inventoryNumbers as $inventoryNumber) {
                $ids[] = $inventoryNumber->id;
            }
        }

        return $this->racks->findFixedRacks($ids);
    }

    /**
     * Live-Suche für die Veranstaltungs-Verknüpfung auf Rechnungen (siehe
     * invoices/form.php) — identisches Muster wie CustomerController::search()
     * & Co. Label kombiniert Veranstaltungsname, Kunde und Zeitraum, damit
     * sich mehrere Veranstaltungen desselben Kunden unterscheiden lassen.
     */
    public function search(Request $request): void
    {
        $search = $request->query('q');
        $entries = $this->queries->ask(new ListRentals($search, null, 1, 20))->items;

        Response::json([
            'items' => array_map(
                static fn (\App\Application\Rental\Query\RentalListEntry $entry): array => [
                    'id' => $entry->rental->id,
                    'label' => sprintf(
                        '%s – %s (%s – %s)',
                        $entry->rental->eventName,
                        $entry->customer->displayName(),
                        $entry->rental->startDate->format('d.m.Y'),
                        $entry->rental->endDate->format('d.m.Y'),
                    ),
                ],
                $entries
            ),
        ]);
    }

    /**
     * Abhol-/Rückgabetermin UND Veranstaltungsort der Veranstaltung als JSON
     * (siehe Rental::$pickupAt/$returnAt/$eventLocation) — wird von
     * invoices/form.php per Fetch abgerufen, um beim Auswählen einer
     * Veranstaltung die Logistik-Termine vorzubelegen (siehe
     * Invoice::$logisticsDate1/$logisticsDate2-Klassendoc) UND den
     * Veranstaltungsort aus der Veranstaltung abzuleiten (Nutzerwunsch: der
     * Veranstaltungsort soll bei verknüpfter Veranstaltung nicht mehr
     * separat zur Auswahl stehen, sondern sich danach richten, siehe
     * entsprechendes <script> in invoices/form.php). Keine Fehlerseite bei
     * unbekannter ID — liefert einfach leere Werte, damit ein knapp daneben
     * liegender/veralteter Aufruf das Formular nicht stört.
     */
    public function logistics(Request $request): void
    {
        $id = $request->param('id');
        $rental = $this->rentals->findById($id);

        Response::json([
            'pickupAt' => $rental?->pickupAt?->format('Y-m-d\TH:i'),
            'returnAt' => $rental?->returnAt?->format('Y-m-d\TH:i'),
            'eventLocation' => $rental?->eventLocation,
        ]);
    }

    public function index(Request $request): void
    {
        // Techniker sehen nur ihre angefragten/eingeplanten Veranstaltungen (Migration 134).
        if ($this->isRestrictedTechnician()) {
            $past = $request->query('vergangene') === '1';
            echo View::page('technicians/rentals', [
                'rows' => $this->queries->ask(new \App\Application\Technician\Query\ListTechnicianRentals(CurrentUser::get()->id, $past)),
                'showPast' => $past,
            ], activeNav: 'rentals', title: t('rentals.title'));

            return;
        }

        $search = $request->query('q');
        $customerId = $this->nullIfEmpty($request->query('kunde'));
        $page = Pagination::page($request);
        $pageSize = Pagination::pageSize($request, CurrentUser::get());

        $result = $this->queries->ask(new ListRentals($search, $customerId, $page, $pageSize));
        $customers = $this->queries->ask(new ListCustomers())->items;

        $viewData = [
            'rentals' => $result->items,
            'customers' => $customers,
            'search' => $search ?? '',
            'selectedCustomerId' => $customerId,
            'page' => $result->page,
            'pageSize' => $result->pageSize,
            'totalCount' => $result->totalCount,
            'totalPages' => $result->totalPages(),
            'paginationBaseUrl' => '/veranstaltungen',
            'paginationQuery' => array_filter([
                'q' => $search ?? '',
                'kunde' => $customerId ?? '',
            ], static fn ($value) => $value !== ''),
        ];

        if (Pagination::isAjax($request)) {
            echo View::render('rentals/_table', $viewData);

            return;
        }

        echo View::page('rentals/index', $viewData, activeNav: 'rentals', title: t('rentals.title'));
    }

    public function create(Request $request): void
    {
        // "?kunde=<ID>" belegt den Kunden vor (Schnellaktion in der Kundenliste).
        $this->renderForm(null, [], \App\Infrastructure\Http\CustomerPrefill::old($request, $this->queries));
    }

    public function store(Request $request): void
    {
        $command = new CreateRental(
            customerId: $request->input('customer_id', '') ?? '',
            startDate: $request->input('start_date', '') ?? '',
            endDate: $request->input('end_date', '') ?? '',
            eventName: $request->input('event_name', '') ?? '',
            eventLocation: $request->input('event_location', '') ?? '',
            deploymentDays: $request->input('deployment_days', '') ?? '',
            blocksOtherRentals: $request->input('blocks_other_rentals') !== null,
            pickupAt: $request->input('pickup_at', '') ?? '',
            returnAt: $request->input('return_at', '') ?? '',
            holidayConfirmed: $request->input('holiday_confirmed') === '1',
            noStrobe: $request->input('no_strobe') !== null,
        );

        try {
            $rentalId = $this->commands->dispatch($command);
            Flash::success(t('rentals.flash.created'));
            \App\Infrastructure\Http\StorageFolderForm::sync(\App\Domain\DocumentStorage\StorageFolderOwnerType::Rental, (string) $rentalId, $request);
            Response::redirect('/veranstaltungen/' . $rentalId);
        } catch (ValidationException $e) {
            $this->renderForm(null, $e->errors(), $this->oldFromCommand($command));
        }
    }

    public function show(Request $request): void
    {
        $id = $request->param('id');
        if (!$this->technicianMayAccess($id)) {
            return;
        }

        try {
            $detail = $this->queries->ask(new GetRental($id));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        // Eigene, auf Technik reduzierte Ansicht ohne Abrechnungsdaten (Migration 134).
        if ($this->isRestrictedTechnician()) {
            echo View::page('technicians/rental-show', [
                'detail' => $detail,
                'assignment' => $this->rentalTechnicians?->findByRentalAndUser($id, CurrentUser::get()->id),
                'team' => $this->queries->ask(new \App\Application\Technician\Query\GetRentalTechnicians($id)),
                'venue' => $detail->rental->venueId !== null ? $this->venues->findById($detail->rental->venueId) : null,
                'warehouses' => $this->queries->ask(new ListWarehouses())->items,
                'spareFuseHints' => $this->spareFuseHints($detail->items),
                'venueFuseConnections' => $this->venueFuseConnections($detail->rental->venueId),
                'costBox' => $this->costBox($id),
            ], activeNav: 'rentals', title: $detail->rental->eventName);

            return;
        }

        // Bundles (Migration 107): Bundles wählbar, nicht einzeln vermietbare
        // Artikel nur über ihr Bundle.
        $articles = $this->queries->ask(new ListArticles(onlyActive: true, onlyRentableIndividually: true))->items;
        $venue = $detail->rental->venueId !== null ? $this->venues->findById($detail->rental->venueId) : null;
        $warehouses = $this->queries->ask(new ListWarehouses())->items;
        $companySettings = $this->queries->ask(new GetCompanySettings());
        $companyAddress = trim(implode(', ', array_filter([
            $companySettings->street,
            trim(($companySettings->postalCode ?? '') . ' ' . ($companySettings->city ?? '')),
        ], static fn ($part) => $part !== null && trim($part) !== '')));

        // Kunden-Checkliste: bereits erzeugten Link (falls vorhanden) für die
        // Anzeige/zum Kopieren auflösen. Fehlt die Basis-URL (Einstellungen >
        // Integrationen), bleibt $customerChecklistUrl null und die View
        // zeigt stattdessen den Hinweis aus $customerChecklistUrlError an —
        // kein harter Fehler auf der sonst funktionierenden Detailseite.
        $customerChecklistToken = $this->customerChecklistTokens->findByRentalId($id);
        $customerChecklistUrl = null;
        $customerChecklistUrlError = null;
        if ($customerChecklistToken !== null) {
            try {
                $customerChecklistUrl = $this->customerChecklistUrlBuilder->url($customerChecklistToken->token);
            } catch (ValidationException $e) {
                $customerChecklistUrlError = implode(' ', $e->errors());
            }
        }

        $voucherRedemption = $this->voucherRedemptions->findByRentalId($id);
        $voucher = $voucherRedemption !== null ? $this->queries->ask(new GetVoucher($voucherRedemption->voucherId)) : null;
        $minutePrograms = $this->queries->ask(new ListMinuteProgramsForRental($id));

        $bookedArticleIds = array_values(array_unique(array_merge(
            array_map(static fn ($entry) => $entry->article->id, $detail->items),
            // Zusätzliche Hinweisdokumente gebuchter Bundles (Bestandteile
            // stecken bereits in $detail->items).
            array_map(static fn ($rentalBundle) => $rentalBundle->bundleArticleId, $this->rentalBundles?->findByRental($id) ?? []),
        )));
        $noticeDocuments = $this->queries->ask(new GetNoticeDocumentsForArticleIds($bookedArticleIds));

        // Anzeige-Label "Hersteller Artikelbezeichnung" je Artikel-ID
        // (Nutzerwunsch). Siehe OfferController::renderForm() für die
        // identische Begründung, warum $articles selbst unverändert bleibt.
        $manufacturersById = [];
        foreach ($this->queries->ask(new ListManufacturers()) as $manufacturer) {
            $manufacturersById[$manufacturer->id] = $manufacturer;
        }
        $articleDisplayNames = [];
        foreach ($articles as $article) {
            $articleDisplayNames[$article->id] = ArticleDisplayName::of($article, $manufacturersById[($article->manufacturerId ?? '')] ?? null);
        }

        // Gebuchte Bundles (Migration 107) mit Anzeige-Label und Bestandteilen,
        // sowie je Artikel die davon durch Bundles belegte Menge.
        $bookedBundles = [];
        $bundleRequiredByArticle = [];
        foreach ($this->rentalBundles?->findByRental($id) ?? [] as $rentalBundle) {
            try {
                $bundleDetail = $this->queries->ask(new \App\Application\Article\Query\GetArticle($rentalBundle->bundleArticleId));
            } catch (NotFoundException) {
                continue;
            }
            $components = $this->bundleResolver?->resolve([$bundleDetail->article])[$bundleDetail->article->id] ?? [];
            $description = $components !== [] ? \App\Application\Article\Query\BundleComponentResolver::describe($components, $rentalBundle->quantity) : '';
            if ($this->bundlePlanner !== null) {
                // Tatsächlich eingeplante Artikel inkl. Alternativen (Migration 111).
                $allocationParts = [];
                foreach ($this->bundlePlanner->allocationsOf($rentalBundle) as $allocatedArticleId => $allocatedQuantity) {
                    $bundleRequiredByArticle[$allocatedArticleId] = ($bundleRequiredByArticle[$allocatedArticleId] ?? 0) + $allocatedQuantity;
                    try {
                        $allocatedDetail = $this->queries->ask(new \App\Application\Article\Query\GetArticle((string) $allocatedArticleId));
                        $allocationParts[] = $allocatedQuantity . '× ' . ArticleDisplayName::of($allocatedDetail->article, $allocatedDetail->manufacturer);
                    } catch (NotFoundException) {
                    }
                }
                if ($allocationParts !== []) {
                    $description = 'eingeplant: ' . implode(', ', $allocationParts);
                }
            } else {
                foreach ($components as $component) {
                    $bundleRequiredByArticle[$component['articleId']] = ($bundleRequiredByArticle[$component['articleId']] ?? 0) + $component['quantity'] * $rentalBundle->quantity;
                }
            }
            $bookedBundles[] = [
                'id' => $rentalBundle->id,
                'label' => ArticleDisplayName::of($bundleDetail->article, $bundleDetail->manufacturer),
                'quantity' => $rentalBundle->quantity,
                'description' => $description,
            ];
        }

        echo View::page('rentals/show', [
            'detail' => $detail,
            'travelSummary' => \App\Domain\Technician\TechnicianAccess::isRestricted(CurrentUser::get()) ? null : $this->travelSummary($detail->rental),
            'seriesContext' => $detail->rental->seriesId !== null ? $this->queries->ask(new \App\Application\RentalSeries\Query\GetRentalSeriesContext($id)) : null,
            'bookedBundles' => $bookedBundles,
            'bookedSets' => $this->bookedSets($id, $articleDisplayNames ?? []),
            'bundleRequiredByArticle' => $bundleRequiredByArticle,
            'articles' => $articles,
            'articleDisplayNames' => $articleDisplayNames,
            'venue' => $venue,
            'warehouses' => $warehouses,
            'companyAddress' => $companyAddress,
            'customerChecklistUrl' => $customerChecklistUrl,
            'customerChecklistUrlError' => $customerChecklistUrlError,
            'voucherRedemption' => $voucherRedemption,
            'voucher' => $voucher,
            'minutePrograms' => $minutePrograms,
            'noticeDocuments' => $noticeDocuments,
            'spareFuseHints' => $this->spareFuseHints($detail->items),
            'venueFuseConnections' => $this->venueFuseConnections($detail->rental->venueId),
            // Betriebsurlaub / exklusive Veranstaltungen (Migration 130)
            // Techniker & Gewerke (Migration 134)
            'technicianTeam' => $this->rentalTechnicians !== null ? $this->queries->ask(new \App\Application\Technician\Query\GetRentalTechnicians($id)) : null,
            'rentalHolidays' => $this->schedule?->holidaysDuring($detail->rental->startDate, $detail->rental->endDate) ?? [],
            'blockingConflicts' => $this->schedule?->blockingConflicts($detail->rental) ?? [],
            // Partner instances (migration 160)
            'partnerRequests' => $this->queries->ask(new \App\Application\Federation\Query\ListPartnerRequestsForRental($id)),
            // Subrentals (migration 199)
            'subrentalBox' => $this->subrentalBox($detail->rental),
            // Work times and extra costs (migration 203)
            'costBox' => $this->costBox($detail->rental->id),
        ], activeNav: 'rentals', title: t('rentals.page_title.detail', ['event' => $detail->rental->eventName]));
    }

    /** Ordnet einen per Code eingegebenen Gutschein dieser Vermietung zu (siehe rentals/show.php, Box "Gutschein"). */
    public function redeemVoucher(Request $request): void
    {
        $id = $request->param('id');

        try {
            $this->commands->dispatch(new RedeemVoucherForRental($id, $request->input('code', '') ?? ''));
            Flash::success('Gutschein wurde eingelöst.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        }

        Response::redirect('/veranstaltungen/' . $id);
    }

    /** Hebt die Zuordnung eines Gutscheins zu dieser Vermietung wieder auf — der Gutschein selbst bleibt erhalten und kann erneut eingelöst werden. */
    public function removeVoucherRedemption(Request $request): void
    {
        $id = $request->param('id');

        try {
            $this->commands->dispatch(new RemoveVoucherRedemption($id));
            Flash::success('Die Gutschein-Zuordnung wurde aufgehoben.');
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }

        Response::redirect('/veranstaltungen/' . $id);
    }

    /** Kunden-Checkliste: Link erzeugen (falls noch keiner existiert) bzw. einen bestehenden unverändert anzeigen. */
    public function issueCustomerChecklistLink(Request $request): void
    {
        $id = $request->param('id');

        try {
            $this->commands->dispatch(new IssueRentalCustomerChecklistToken($id, forceNew: false));
            Flash::success(t('rentals.show.customer_checklist.flash.link_created'));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . $id);
    }

    /** Kunden-Checkliste: einen NEUEN Link erzeugen — macht einen ggf. bereits an den Kunden herausgegebenen Link ungültig. */
    public function regenerateCustomerChecklistLink(Request $request): void
    {
        $id = $request->param('id');

        try {
            $this->commands->dispatch(new IssueRentalCustomerChecklistToken($id, forceNew: true));
            Flash::success(t('rentals.show.customer_checklist.flash.link_regenerated'));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . $id);
    }

    /** Kunden-Checkliste: Link sofort per E-Mail an die hinterlegte Kunden-Adresse verschicken. */
    public function emailCustomerChecklistLink(Request $request): void
    {
        $id = $request->param('id');

        try {
            $detail = $this->queries->ask(new GetRental($id));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        $recipient = $detail->customer->email;
        if ($recipient === null || trim($recipient) === '') {
            Flash::error(t('rentals.show.customer_checklist.flash.no_customer_email'));
            Response::redirect('/veranstaltungen/' . $id);

            return;
        }

        try {
            $this->commands->dispatch(new EmailRentalCustomerChecklist($id, $recipient));
            Flash::success(t('rentals.show.customer_checklist.flash.emailed', ['recipient' => $recipient]));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (MailerException $e) {
            Flash::error(t('rentals.flash.email_failed', ['error' => $e->getMessage()]));
        }

        Response::redirect('/veranstaltungen/' . $id);
    }

    /** Verschickt alle für die gebuchten Artikel hinterlegten Hinweisdokumente (siehe SendNoticeDocumentsToCustomerHandler) an eine frei wählbare Adresse. */
    public function sendNoticeDocuments(Request $request): void
    {
        $id = $request->param('id');
        $recipient = $request->input('recipient_email', '') ?? '';

        try {
            $this->commands->dispatch(new SendNoticeDocumentsToCustomer($id, $recipient));
            Flash::success(t('rentals.flash.notice_documents_sent', ['recipient' => $recipient]));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (MailerException $e) {
            Flash::error(t('rentals.flash.email_failed', ['error' => $e->getMessage()]));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . $id);
    }

    /** Aktualisiert die optionale Transport-/Logistik-Zuordnung (Lagerorte + Termine, siehe UpdateRentalLogisticsHandler) auf der Detailseite. */
    public function updateLogistics(Request $request): void
    {
        $id = $request->param('id');

        $command = new UpdateRentalLogistics(
            rentalId: $id,
            pickupWarehouseId: $request->input('pickup_warehouse_id'),
            pickupAt: $request->input('pickup_at'),
            returnWarehouseId: $request->input('return_warehouse_id'),
            returnAt: $request->input('return_at'),
            transportNote: $request->input('transport_note'),
        );

        try {
            $this->commands->dispatch($command);
            Flash::success(t('rentals.logistics.flash.updated'));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . $id);
    }

    public function edit(Request $request): void
    {
        $id = $request->param('id');

        try {
            $detail = $this->queries->ask(new GetRental($id));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        $this->renderForm($detail->rental, [], [], $detail->rental->id);
    }

    /**
     * Beladungsliste: ordnet die bereits ausgegebenen Posten (konkrete
     * Inventarnummern) dieser Veranstaltung einem Fahrzeug zu und zeigt je
     * Fahrzeug das Gesamtgewicht sowie einen Überladungs-Hinweis an (siehe
     * GetRentalLoadingListHandler/VehicleLoadCalculator).
     */
    public function loadingList(Request $request): void
    {
        $id = $request->param('id');

        try {
            $loadingList = $this->queries->ask(new GetRentalLoadingList($id));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        echo View::page('rentals/loading-list', [
            'loadingList' => $loadingList,
        ], activeNav: 'rentals', title: t('rentals.page_title.loading_list', ['event' => $loadingList->rental->eventName]));
    }

    public function assignVehicleLoad(Request $request): void
    {
        $rentalId = $request->param('id');
        $rentalIssuedItemId = $request->input('rental_issued_item_id', '') ?? '';
        $vehicleId = $request->input('vehicle_id', '') ?? '';

        try {
            $this->commands->dispatch(new AssignRentalVehicleLoad($rentalIssuedItemId, $vehicleId));
            Flash::success(t('rentals.loading_list.flash.assigned'));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . $rentalId . '/beladung');
    }

    public function removeVehicleLoad(Request $request): void
    {
        $rentalId = $request->param('id');
        $rentalIssuedItemId = $request->input('rental_issued_item_id', '') ?? '';

        try {
            $this->commands->dispatch(new RemoveRentalVehicleLoad($rentalIssuedItemId));
            Flash::success(t('rentals.loading_list.flash.unassigned'));
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }

        Response::redirect('/veranstaltungen/' . $rentalId . '/beladung');
    }

    public function setVehicleTow(Request $request): void
    {
        $rentalId = $request->param('id');
        $towedVehicleId = $request->input('towed_vehicle_id', '') ?? '';
        $towingVehicleId = $request->input('towing_vehicle_id', '') ?? '';

        try {
            $this->commands->dispatch(new SetRentalVehicleTow($rentalId, $towedVehicleId, $towingVehicleId));
            Flash::success(t('rentals.loading_list.flash.tow_assigned'));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . $rentalId . '/beladung');
    }

    public function removeVehicleTow(Request $request): void
    {
        $rentalId = $request->param('id');
        $towedVehicleId = $request->input('towed_vehicle_id', '') ?? '';

        $this->commands->dispatch(new RemoveRentalVehicleTow($rentalId, $towedVehicleId));
        Flash::success(t('rentals.loading_list.flash.tow_removed'));

        Response::redirect('/veranstaltungen/' . $rentalId . '/beladung');
    }

    /** Erstellt aus dieser Veranstaltung eine neue Entwurfs-Rechnung (siehe CreateInvoiceFromRentalHandler) und leitet auf deren Bearbeitungsseite weiter, damit der Benutzer die vorgeschlagenen Preise vor dem Versenden prüfen/anpassen kann. */
    public function createInvoice(Request $request): void
    {
        $id = $request->param('id');

        try {
            $invoiceId = $this->commands->dispatch(new CreateInvoiceFromRental($id));
            Flash::success(t('rentals.show.invoice_created'));
            Response::redirect('/rechnungen/' . $invoiceId . '/bearbeiten');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . $id);
    }

    /** Exportiert die Packliste (geplante Artikel inkl. Menge/Ausgabestand) dieser Veranstaltung als PDF-Download. */
    public function exportPackingListPdf(Request $request): void
    {
        $id = $request->param('id');

        try {
            $detail = $this->queries->ask(new GetRental($id));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        $companySettings = $this->queries->ask(new GetCompanySettings());
        $layout = $this->queries->ask(new \App\Application\Settings\Query\GetPdfLayoutSettings(\App\Domain\Settings\PdfLayout\PdfDocumentType::PackingList));
        $pdf = $this->packingListPdfGenerator->generate($detail, $companySettings, $layout);

        $filename = 'Packliste-' . $this->sanitizeFilename($detail->rental->eventName !== '' ? $detail->rental->eventName : $detail->rental->id) . '.pdf';

        Response::inlinePdf($pdf, $filename);
    }

    /** Verschickt dieselbe Packliste (siehe exportPackingListPdf) per E-Mail als PDF-Anhang statt als Download. */
    public function emailPackingListPdf(Request $request): void
    {
        $id = $request->param('id');
        $recipient = trim($request->input('recipient_email', '') ?? '');
        $note = trim($request->input('note', '') ?? '');

        try {
            $this->commands->dispatch(new EmailPackingListPdf($id, $recipient, $note !== '' ? $note : null));
            Flash::success(t('rentals.flash.pdf_emailed', ['recipient' => $recipient]));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (MailerException $e) {
            Flash::error(t('rentals.flash.email_failed', ['error' => $e->getMessage()]));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . $id);
    }

    public function update(Request $request): void
    {
        $id = $request->param('id');

        $command = new UpdateRental(
            id: $id,
            customerId: $request->input('customer_id', '') ?? '',
            startDate: $request->input('start_date', '') ?? '',
            endDate: $request->input('end_date', '') ?? '',
            eventName: $request->input('event_name', '') ?? '',
            eventLocation: $request->input('event_location', '') ?? '',
            deploymentDays: $request->input('deployment_days', '') ?? '',
            blocksOtherRentals: $request->input('blocks_other_rentals') !== null,
            pickupAt: $request->input('pickup_at', '') ?? '',
            returnAt: $request->input('return_at', '') ?? '',
            holidayConfirmed: $request->input('holiday_confirmed') === '1',
            noStrobe: $request->input('no_strobe') !== null,
        );

        try {
            // Ordner im Dateiablagesystem (Migration 148): Ändert diese Bearbeitung
            // den Namen laut Namensregel, wird nachgefragt, ob der Ordner mitzieht.
            $folderPathBefore = \App\Infrastructure\Http\StorageFolderForm::expectedPath(\App\Domain\DocumentStorage\StorageFolderOwnerType::Rental, $id);
            $this->commands->dispatch($command);
            Flash::success(t('rentals.flash.updated'));
            \App\Infrastructure\Http\StorageFolderForm::sync(\App\Domain\DocumentStorage\StorageFolderOwnerType::Rental, $id, $request);
            \App\Infrastructure\Http\StorageFolderForm::askAboutRename(\App\Domain\DocumentStorage\StorageFolderOwnerType::Rental, $id, $folderPathBefore);
            Response::redirect('/veranstaltungen/' . $id);
        } catch (ValidationException $e) {
            $detail = $this->queries->ask(new GetRental($id));
            $this->renderForm($detail->rental, $e->errors(), $this->oldFromCommand($command), $id);
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());
        }
    }

    public function destroy(Request $request): void
    {
        $id = $request->param('id');

        try {
            $folderToDelete = \App\Infrastructure\Http\StorageFolderForm::folderToDelete(\App\Domain\DocumentStorage\StorageFolderOwnerType::Rental, $id, $request);
            $this->commands->dispatch(new DeleteRental($id));
            Flash::success(t('rentals.flash.deleted'));
            \App\Infrastructure\Http\StorageFolderForm::deleteFolder($folderToDelete);
            Response::redirect('/veranstaltungen');
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());
        }
    }

    public function addItem(Request $request): void
    {
        $rentalId = $request->param('id');
        $articleId = $request->input('article_id', '') ?? '';
        $quantity = $request->input('quantity', '') ?? '';

        try {
            $this->commands->dispatch(new AddRentalItem($rentalId, $articleId, $quantity));
            Flash::success(t('rentals.flash.item_added_full'));
            $this->warnAboutShortages($rentalId, [$articleId]);
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . $rentalId);
    }

    /**
     * Mehrere Artikel auf einmal hinzufügen (Artikel-Auswahl-Modal, wie bei
     * den Dokumenten). Jede Zeile läuft durch AddRentalItem (Verfügbarkeit,
     * Bundles usw.); fehlgeschlagene Zeilen werden gesammelt gemeldet.
     */
    public function addItems(Request $request): void
    {
        $rentalId = $request->param('id');
        $rows = $request->post['items'] ?? [];
        $added = 0;
        $errors = [];
        $addedArticleIds = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (!is_array($row) || trim((string) ($row['article_id'] ?? '')) === '') {
                continue;
            }
            try {
                $this->commands->dispatch(new AddRentalItem($rentalId, (string) $row['article_id'], (string) ($row['quantity'] ?? '1')));
                $added++;
                $addedArticleIds[] = (string) $row['article_id'];
            } catch (ValidationException $e) {
                $errors[] = implode(' ', $e->errors());
            } catch (NotFoundException $e) {
                if ($added === 0 && $errors === [] && str_contains($e->getMessage(), $rentalId)) {
                    Response::notFound($e->getMessage());

                    return;
                }
                $errors[] = $e->getMessage();
            }
        }
        if ($added > 0) {
            Flash::success($added === 1 ? t('rentals.flash.item_added_full') : $added . ' Artikel wurden hinzugefügt.');
        }
        if ($errors !== []) {
            Flash::error(implode(' ', array_unique($errors)));
        }
        if ($addedArticleIds !== []) {
            $this->warnAboutShortages($rentalId, $addedArticleIds);
        }

        Response::redirect('/veranstaltungen/' . $rentalId);
    }

    /** Entfernt ein gebuchtes Bundle samt Bestandteil-Mengen (Migration 107). */
    public function removeBundle(Request $request): void
    {
        $rentalId = $request->input('rental_id', '') ?? '';

        try {
            $this->commands->dispatch(new \App\Application\Rental\Command\RemoveRentalBundle($request->param('id')));
            Flash::success(t('rentals.flash.bundle_removed'));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }

        Response::redirect('/veranstaltungen/' . $rentalId);
    }

    /** Set-Buchung samt eingeplanter Mengen entfernen (Migration 113). */
    public function removeSetBooking(Request $request): void
    {
        $rentalId = $request->input('rental_id', '') ?? '';

        try {
            $this->commands->dispatch(new \App\Application\Rental\Command\RemoveRentalSetBooking($request->param('id')));
            Flash::success(t('rentals.flash.set_removed'));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }

        Response::redirect('/veranstaltungen/' . $rentalId);
    }

    /**
     * Gebuchte Sets für die Veranstaltungsseite.
     *
     * @param array<string, string> $articleDisplayNames
     * @return list<array{id: string, label: string, quantity: int, description: string}>
     */
    private function bookedSets(string $rentalId, array $articleDisplayNames): array
    {
        $result = [];
        foreach ($this->setBookings?->findByRental($rentalId) ?? [] as $booking) {
            try {
                $setDetail = $this->queries->ask(new \App\Application\ArticleSet\Query\GetArticleSet($booking->setId));
            } catch (NotFoundException) {
                continue;
            }
            $upgradeNames = [];
            foreach ($booking->upgradeIds as $upgradeId) {
                $upgrade = $setDetail->upgrade($upgradeId);
                if ($upgrade !== null) {
                    $upgradeNames[] = $upgrade['name'];
                }
            }
            $parts = [];
            foreach ($booking->allocations as $articleId => $quantity) {
                $parts[] = $quantity . '× ' . ($articleDisplayNames[$articleId] ?? $articleId);
            }
            $result[] = [
                'id' => $booking->id,
                'label' => $setDetail->set->name . ($upgradeNames !== [] ? ' + ' . implode(', ', $upgradeNames) : ''),
                'quantity' => $booking->quantity,
                'description' => $parts !== [] ? 'eingeplant: ' . implode(', ', $parts) : '',
            ];
        }

        return $result;
    }

    public function updateItem(Request $request): void
    {
        $itemId = $request->param('id');
        $rentalId = $request->input('rental_id', '') ?? '';
        $quantity = $request->input('quantity', '') ?? '';

        try {
            $this->commands->dispatch(new UpdateRentalItem($itemId, $quantity));
            Flash::success(t('rentals.flash.item_quantity_updated'));
            if ($rentalId !== '') {
                $this->warnAboutShortages($rentalId);
            }
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . $rentalId);
    }

    public function deleteItem(Request $request): void
    {
        $itemId = $request->param('id');
        $rentalId = $request->input('rental_id', '') ?? '';

        try {
            $this->commands->dispatch(new DeleteRentalItem($itemId));
            Flash::success(t('rentals.flash.item_removed_full'));
        } catch (ConflictException|NotFoundException $e) {
            Flash::error($e->getMessage());
        }

        Response::redirect('/veranstaltungen/' . $rentalId);
    }

    /** Ausgabe-Checkliste: tatsächlich ausgegebenes Material anhand der Inventarnummer erfassen. */
    public function checklist(Request $request): void
    {
        if (!$this->technicianMayAccess($request->param('id'))) {
            return;
        }
        $id = $request->param('id');

        try {
            $detail = $this->queries->ask(new GetRental($id));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        // Für jeden geplanten Artikel die verfügbaren (noch nicht in dieser
        // Veranstaltung ausgegebenen) Inventarnummern zusammenstellen.
        $availableByArticle = [];
        foreach ($detail->items as $entry) {
            $issuedIds = array_map(
                fn ($issued) => $issued->inventoryNumber->id,
                array_filter($detail->issuedItems, fn ($issued) => $issued->article->id === $entry->article->id)
            );
            $all = $this->inventoryNumbers->findActiveByArticle($entry->article->id);
            $availableByArticle[$entry->article->id] = array_values(array_filter(
                $all,
                fn ($inv) => !in_array($inv->id, $issuedIds, true)
            ));
        }

        // Inspections (migration 190): planned (not yet issued) units without a
        // valid inspection, for the collective confirmation / release.
        $inspectionUnits = [];
        foreach ($availableByArticle as $units) {
            foreach ($units as $unit) {
                $inspectionUnits[$unit->id] = $unit;
            }
        }
        $inspectionStates = $this->inspectionGate?->statesForRental($detail->rental, array_values($inspectionUnits)) ?? [];
        // Routine maintenance (migration 208): planned units with due or soon due maintenance.
        $routineMaintenanceStates = $this->routineMaintenanceGate?->statesForRental($detail->rental, array_values($inspectionUnits)) ?? [];

        echo View::page('rentals/checklist', [
            'detail' => $detail,
            'availableByArticle' => $availableByArticle,
            'inspectionStates' => $inspectionStates,
            'inspectionUnits' => $inspectionUnits,
            'routineMaintenanceStates' => $routineMaintenanceStates,
            'inspectionFocusUnit' => (string) ($request->query('pruefung') ?? ''),
            'canReleaseInspections' => \App\Infrastructure\Http\Auth\CurrentUser::get()?->isAdministrator() ?? false,
            'rentalTermsMarkdown' => $this->legalSettings->get()->rentalTermsMarkdown,
            'fixedRacks' => $this->fixedRacks($detail, $availableByArticle),
            'spareFuseHints' => $this->spareFuseHints($detail->items),
            'venueFuseConnections' => $this->venueFuseConnections($detail->rental->venueId),
        ], activeNav: 'rentals', title: t('rentals.page_title.checklist', ['event' => $detail->rental->eventName]));
    }

    /** Vermietbedingungen-Unterschrift (iPad) auf der Ausgabe-Checkliste. */
    public function signTerms(Request $request): void
    {
        if (!$this->technicianMayAccess($request->param('id'))) {
            return;
        }
        $rentalId = $request->param('id');
        $signatureDataUrl = $request->input('signature_data_url', '') ?? '';

        try {
            $this->commands->dispatch(new SignRentalTerms($rentalId, $signatureDataUrl));
            Flash::success(t('rentals.flash.terms_signed_full'));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . $rentalId . '/ausgabe');
    }

    /** Ausweisprüfung (einmalig je Kunde) auf der Ausgabe-Checkliste. */
    public function confirmIdChecked(Request $request): void
    {
        if (!$this->technicianMayAccess($request->param('id'))) {
            return;
        }
        $rentalId = $request->param('id');
        $customerId = $request->input('customer_id', '') ?? '';

        try {
            $this->commands->dispatch(new ConfirmCustomerIdChecked($customerId));
            Flash::success(t('rentals.flash.id_checked_full'));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . $rentalId . '/ausgabe');
    }

    public function issueItem(Request $request): void
    {
        if (!$this->technicianMayAccess($request->param('id'))) {
            return;
        }
        $rentalId = $request->param('id');
        $inventoryNumberId = $request->input('inventory_number_id', '') ?? '';
        // Barcode-/Handscanner-Workflow: statt der Dropdown-Auswahl kann die
        // Inventarnummer direkt als Text gescannt/eingetippt werden (siehe
        // das separate Scan-Eingabefeld oben auf der Ausgabe-Checkliste).
        $scannedNumber = trim($request->input('number', '') ?? '');

        if ($inventoryNumberId === '' && $scannedNumber !== '') {
            $normalized = Prefix::normalize($scannedNumber);
            $inventoryNumber = $this->inventoryNumbers->findByNumber($normalized);

            if ($inventoryNumber === null) {
                Flash::error(t('rentals.flash.inventory_number_not_found', ['number' => $scannedNumber]));
                Response::redirect('/veranstaltungen/' . $rentalId . '/ausgabe');

                return;
            }

            $inventoryNumberId = $inventoryNumber->id;
        }

        try {
            $this->commands->dispatch(new IssueRentalItem($rentalId, $inventoryNumberId));
            Flash::success(t('rentals.flash.issued_full'));
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $inspectionUnit = $errors[\App\Application\Inspection\RentalInspectionGate::UNIT_ERROR_KEY] ?? null;
            unset($errors[\App\Application\Inspection\RentalInspectionGate::UNIT_ERROR_KEY]);
            Flash::error(implode(' ', $errors));
            if ($inspectionUnit !== null) {
                // Inspection warning or block: open the dialog for just this unit.
                Response::redirect('/veranstaltungen/' . $rentalId . '/ausgabe?pruefung=' . rawurlencode($inspectionUnit) . '#pruefungen');

                return;
            }
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . $rentalId . '/ausgabe');
    }

    /**
     * Inspections (migration 190): confirms the inspection warnings of the
     * selected units for this rental; with issue_unit the unit is issued
     * right away (single confirmation after a scan).
     */
    public function confirmInspections(Request $request): void
    {
        $this->handleInspectionAction($request, function (\App\Domain\Rental\Rental $rental, array $units): string {
            $count = $this->inspectionGate->confirm($rental, $units, \App\Infrastructure\Http\Auth\CurrentUser::get());

            return t('rentals.flash.inspections_confirmed', ['count' => (string) $count]);
        });
    }

    /** Inspections (migration 190): an administrator releases blocked units (reason required, logged). */
    public function releaseInspections(Request $request): void
    {
        $this->handleInspectionAction($request, function (\App\Domain\Rental\Rental $rental, array $units) use ($request): string {
            $count = $this->inspectionGate->release(
                $rental,
                $units,
                \App\Infrastructure\Http\Auth\CurrentUser::get(),
                (string) ($request->input('scope') ?? ''),
                $request->input('valid_until'),
                $request->input('reason'),
            );

            return t('rentals.flash.inspections_released', ['count' => (string) $count]);
        });
    }

    /** @param callable(\App\Domain\Rental\Rental, \App\Domain\InventoryNumber\InventoryNumber[]): string $action */
    private function handleInspectionAction(Request $request, callable $action): void
    {
        $rentalId = $request->param('id');
        if (!$this->technicianMayAccess($rentalId)) {
            return;
        }
        $rental = $this->rentals->findById($rentalId);
        if ($rental === null || $this->inspectionGate === null) {
            Response::notFound(t('rentals.flash.not_found'));

            return;
        }
        $units = [];
        foreach ($request->inputArray('unit_ids') as $unitId) {
            $unit = $this->inventoryNumbers->findById($unitId);
            if ($unit !== null) {
                $units[] = $unit;
            }
        }
        $issueUnitId = (string) ($request->input('issue_unit') ?? '');
        try {
            Flash::success($action($rental, $units));
            if ($issueUnitId !== '') {
                $this->commands->dispatch(new IssueRentalItem($rentalId, $issueUnitId));
                Flash::appendSuccess(t('rentals.flash.issued_full'));
            }
        } catch (ValidationException $e) {
            $errors = $e->errors();
            unset($errors[\App\Application\Inspection\RentalInspectionGate::UNIT_ERROR_KEY]);
            Flash::error(implode(' ', $errors));
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }
        Response::redirect('/veranstaltungen/' . $rentalId . '/ausgabe');
    }

    public function unissueItem(Request $request): void
    {
        $issuedItemId = $request->param('id');
        $rentalId = $request->input('rental_id', '') ?? '';

        try {
            $this->commands->dispatch(new UnissueRentalItem($issuedItemId));
            Flash::success(t('rentals.flash.unissued'));
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }

        Response::redirect('/veranstaltungen/' . $rentalId . '/ausgabe');
    }

    /** Bestätigt im Zubehör-Modal die Vollständigkeitsprüfung für einen Posten. */
    public function confirmAccessories(Request $request): void
    {
        if (!$this->technicianMayAccess($request->param('id'))) {
            return;
        }
        $rentalId = $request->param('id');
        $rentalItemId = $request->input('rental_item_id', '') ?? '';

        try {
            $this->commands->dispatch(new ConfirmRentalItemAccessories($rentalItemId));
            Flash::success(t('rentals.flash.accessories_confirmed_full'));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . $rentalId . '/ausgabe');
    }

    /** Bestätigt im Vor-Ausgabe-Check-Modal die Prüfung für einen Posten (z. B. "Default Show bei Digitalpult geladen"). */
    public function confirmPreIssueChecks(Request $request): void
    {
        if (!$this->technicianMayAccess($request->param('id'))) {
            return;
        }
        $rentalId = $request->param('id');
        $rentalItemId = $request->input('rental_item_id', '') ?? '';

        try {
            $this->commands->dispatch(new ConfirmRentalItemPreIssueChecks($rentalItemId));
            Flash::success(t('rentals.flash.pre_issue_checks_confirmed_full'));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . $rentalId . '/ausgabe');
    }

    /** Rückgabe-Checkliste: bereits ausgegebenes Material anhand der Inventarnummer als zurückgegeben erfassen. */
    public function returnChecklist(Request $request): void
    {
        if (!$this->technicianMayAccess($request->param('id'))) {
            return;
        }
        $id = $request->param('id');

        try {
            $detail = $this->queries->ask(new GetRental($id));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        echo View::page('rentals/return-checklist', [
            'detail' => $detail,
            'fixedRacks' => $this->fixedRacks($detail),
        ], activeNav: 'rentals', title: t('rentals.page_title.return_checklist', ['event' => $detail->rental->eventName]));
    }

    public function returnItem(Request $request): void
    {
        if (!$this->technicianMayAccess($request->param('id'))) {
            return;
        }
        $rentalId = $request->param('id');
        $issuedItemId = $request->input('issued_item_id', '') ?? '';
        // Barcode-/Handscanner-Workflow: statt der Dropdown-Auswahl kann die
        // Inventarnummer direkt als Text gescannt/eingetippt werden.
        $scannedNumber = trim($request->input('number', '') ?? '');
        $functionTestPassed = $request->input('function_test_passed', '1') === '1';

        if ($issuedItemId === '' && $scannedNumber !== '') {
            $normalized = Prefix::normalize($scannedNumber);
            $inventoryNumber = $this->inventoryNumbers->findByNumber($normalized);

            if ($inventoryNumber === null) {
                Flash::error(t('rentals.flash.inventory_number_not_found', ['number' => $scannedNumber]));
                Response::redirect('/veranstaltungen/' . $rentalId . '/rueckgabe');

                return;
            }

            $issuedItem = $this->issuedItems->findActiveByRentalAndInventoryNumber($rentalId, $inventoryNumber->id);
            if ($issuedItem === null) {
                Flash::error(t('rentals.flash.inventory_number_not_open', ['number' => $scannedNumber]));
                Response::redirect('/veranstaltungen/' . $rentalId . '/rueckgabe');

                return;
            }

            $issuedItemId = $issuedItem->id;
        }

        try {
            $user = CurrentUser::get();
            $rmaKind = trim((string) $request->input('rma_kind', ''));
            $blockUnit = $request->input('block_unit');
            $accessoryReturns = self::accessoryReturnInput($request);
            $accessoryRmaKind = trim((string) $request->input('accessory_rma_kind', ''));
            $damageId = $this->commands->dispatch(new ReturnRentalItem(
                $issuedItemId,
                $functionTestPassed,
                // Damages (migration 192): details of the damage reported for a failed test.
                damageDescription: $request->input('damage_description'),
                blockUnit: $blockUnit !== null ? $blockUnit === '1' : null,
                rmaKind: $rmaKind !== '' ? $rmaKind : null,
                reportedByUserId: $user?->id,
                reportedByName: $user?->displayName(),
                // Routine maintenance (migration 208): hour counter readings.
                counterReadings: RoutineMaintenanceController::readingInput($request),
                confirmImplausibleReadings: $request->input('confirm_implausible') !== null,
                // Missing accessories (migration 209)
                accessoryReturns: $accessoryReturns,
                accessoryProvisional: $request->input('accessory_provisional', '1') === '1',
                accessoryBlockUnit: $request->input('accessory_block_unit') === '1',
                accessoryRmaKind: $accessoryRmaKind !== '' ? $accessoryRmaKind : null,
            ));
            if (is_string($damageId)) {
                foreach ($request->fileList('files') as $file) {
                    try {
                        $this->commands->dispatch(new \App\Application\Damage\Command\AttachDamageFile($damageId, $file));
                    } catch (ValidationException $e) {
                        Flash::error(implode(' ', $e->errors()));
                    }
                }
            }
            Flash::success($functionTestPassed
                ? t('rentals.flash.return_recorded')
                : (is_string($damageId) ? 'Rückgabe erfasst. Für das defekte Exemplar wurde ein Schaden gemeldet.' : t('rentals.flash.return_recorded_failed_test')));
            $missingLines = count(array_filter($accessoryReturns, static fn (array $row) => $row['missing']));
            if ($missingLines > 0) {
                Flash::appendSuccess($missingLines === 1
                    ? 'Für fehlendes Zubehör wurde ein Schaden angelegt.'
                    : "Für fehlendes Zubehör wurden {$missingLines} Schäden angelegt.");
            }
            foreach ($this->routineMaintenance?->pullNotices() ?? [] as $notice) {
                Flash::appendSuccess($notice);
            }
        } catch (ValidationException $e) {
            // Routine maintenance (migration 208): missing or implausible counter reading.
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . $rentalId . '/rueckgabe');
    }

    /**
     * Missing accessories (migration 209): returned pieces per accessory line
     * from the return checklist. 'missing' is only a hint for the flash message,
     * the handler checks the quantities against the article.
     *
     * @return array<string, array{returned: string, unit_value: string, missing: bool}>
     */
    private static function accessoryReturnInput(Request $request): array
    {
        $values = $request->inputMap('accessory_value');
        $expected = $request->inputMap('accessory_expected');
        $input = [];
        foreach ($request->inputMap('accessory_returned') as $accessoryId => $returned) {
            $returned = trim((string) $returned);
            $input[(string) $accessoryId] = [
                'returned' => $returned,
                'unit_value' => trim((string) ($values[$accessoryId] ?? '')),
                'missing' => $returned !== '' && isset($expected[$accessoryId]) && (int) $returned < (int) $expected[$accessoryId],
            ];
        }

        return $input;
    }

    public function undoReturnItem(Request $request): void
    {
        $issuedItemId = $request->param('id');
        $rentalId = $request->input('rental_id', '') ?? '';

        try {
            $this->commands->dispatch(new UndoReturnRentalItem($issuedItemId));
            Flash::success(t('rentals.flash.return_undo_full'));
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }

        Response::redirect('/veranstaltungen/' . $rentalId . '/rueckgabe');
    }

    /** @param array<string, string> $errors @param array<string, mixed> $old */
    private function renderForm(?Rental $rental, array $errors, array $old, ?string $editingId = null): void
    {
        $customers = $this->queries->ask(new ListCustomers())->items;
        $venues = $this->venues->findAll();

        // Für die clientseitige Warnung "Stromverteiler mit eigenem RCD
        // nötig" im Veranstaltungsformular (siehe rentals/form.php): Name
        // (klein geschrieben, für den Abgleich mit dem frei eingegebenen
        // Text im Veranstaltungsort-Feld) => needsDistributorWithRcd, als
        // JSON eingebettet, EINE zusätzliche Abfrage statt N+1.
        $venueIds = array_map(static fn ($venue) => $venue->id, $venues);
        $needsDistributorFlagsById = $this->queries->ask(new GetVenuesNeedDistributorFlags($venueIds));
        $needsDistributorFlagsByName = [];
        foreach ($venues as $venue) {
            $needsDistributorFlagsByName[mb_strtolower($venue->name)] = $needsDistributorFlagsById[$venue->id] ?? false;
        }

        echo View::page('rentals/form', [
            'rental' => $rental,
            'customers' => $customers,
            'venues' => $venues,
            'needsDistributorFlagsByName' => $needsDistributorFlagsByName,
            // Betriebsurlaub (Migration 130): für Hinweis, Abhol-/Rückgabefelder und Bestätigung im Formular.
            'companyHolidays' => array_values(array_filter(
                $this->schedule?->allHolidays() ?? [],
                static fn ($h) => $h->endDate >= (new \DateTimeImmutable('today'))->modify('-1 year'),
            )),
            'errors' => $errors,
            'old' => $old,
            'editingId' => $editingId,
        ], activeNav: 'rentals', title: $rental !== null ? t('rentals.edit') : t('rentals.new'));
    }

    /** @return array<string, mixed> */
    private function oldFromCommand(CreateRental|UpdateRental $command): array
    {
        return [
            'customer_id' => $command->customerId,
            'start_date' => $command->startDate,
            'end_date' => $command->endDate,
            'event_name' => $command->eventName,
            'event_location' => $command->eventLocation,
            'deployment_days' => $command->deploymentDays,
            'blocks_other_rentals' => $command->blocksOtherRentals,
            'no_strobe' => $command->noStrobe,
            'pickup_at' => $command->pickupAt,
            'return_at' => $command->returnAt,
        ];
    }

    private function nullIfEmpty(?string $value): ?string
    {
        return $value === null || $value === '' ? null : $value;
    }

    /** Erzeugt einen für einen Dateinamen sicheren Bestandteil (keine Pfad-/Sonderzeichen). */
    private function sanitizeFilename(string $value): string
    {
        $normalized = preg_replace('/[^A-Za-z0-9_\-]+/', '-', $value) ?? '';
        $normalized = trim($normalized, '-');

        return $normalized !== '' ? $normalized : 'Veranstaltung';
    }
}
