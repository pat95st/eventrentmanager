<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Article\Command\CreateArticle;
use App\Application\Command\CommandBus;
use App\Application\Query\QueryBus;
use App\Application\Settings\Query\GetCompanySettings;
use App\Application\Subrental\Command\CancelSubrental;
use App\Application\Subrental\Command\CompleteSubrental;
use App\Application\Subrental\Command\CreateSubrental;
use App\Application\Subrental\Command\DeleteSubrental;
use App\Application\Subrental\Command\EmailSubrentalOrder;
use App\Application\Subrental\Command\LinkSubrentalReceipt;
use App\Application\Subrental\Command\MarkSubrentalOrdered;
use App\Application\Subrental\Command\MarkSubrentalReceived;
use App\Application\Subrental\Command\MarkSubrentalReturned;
use App\Application\Subrental\Command\ReceiveSubrentalItem;
use App\Application\Subrental\Command\ReturnSubrentalItemToSupplier;
use App\Application\Subrental\Command\SubrentalInput;
use App\Application\Subrental\Command\UpdateSubrental;
use App\Application\Subrental\Command\UpdateSubrentalSettings;
use App\Application\Subrental\Query\GetSubrental;
use App\Application\Subrental\Query\GetSubrentalReport;
use App\Application\Subrental\Query\ListSubrentals;
use App\Application\Subrental\Query\SubrentalDetail;
use App\Application\Subrental\Query\SubrentalReport;
use App\Application\Subrental\RentalShortageService;
use App\Application\Command\CommandInterface;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Category\CategoryRepositoryInterface;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Manufacturer\ManufacturerRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Subrental\SubrentalFilter;
use App\Domain\Subrental\SubrentalPricingMode;
use App\Domain\Subrental\SubrentalSettingsRepositoryInterface;
use App\Domain\Subrental\SubrentalStatus;
use App\Domain\Supplier\Supplier;
use App\Domain\Supplier\SupplierRepositoryInterface;
use App\Domain\Supplier\SupplierType;
use App\Infrastructure\Http\Auth\CurrentUser;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Pagination;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;
use App\Infrastructure\Mail\MailerException;
use App\Infrastructure\Pdf\SubrentalOrderPdfGenerator;
use DateTimeImmutable;
use function App\Infrastructure\Http\t;

/** Subrentals (migration 199): orders of material from third-party suppliers. */
final class SubrentalController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly SupplierRepositoryInterface $suppliers,
        private readonly RentalRepositoryInterface $rentals,
        private readonly CustomerRepositoryInterface $customers,
        private readonly ManufacturerRepositoryInterface $manufacturers,
        private readonly CategoryRepositoryInterface $categories,
        private readonly SubrentalSettingsRepositoryInterface $settings,
        private readonly SubrentalOrderPdfGenerator $pdfGenerator,
        private readonly RentalShortageService $shortages,
        private readonly ArticleRepositoryInterface $articles,
        // Overbooking overview: last prices of the chosen supplier.
        private readonly ?\App\Domain\Subrental\SubrentalRepositoryInterface $subrentals = null,
    ) {
    }

    public function index(Request $request): void
    {
        $search = $this->nullIfEmpty($request->query('q'));
        $statusRaw = $this->nullIfEmpty($request->query('status'));
        $status = $statusRaw !== null ? SubrentalStatus::tryFrom($statusRaw) : null;
        $supplierId = $this->nullIfEmpty($request->query('lieferant'));
        $fromRaw = $this->nullIfEmpty($request->query('von'));
        $untilRaw = $this->nullIfEmpty($request->query('bis'));
        $dueOnly = $request->query('faellig') === '1';

        $filter = new SubrentalFilter(
            search: $search,
            status: $status,
            supplierId: $supplierId,
            from: $this->date($fromRaw),
            until: $this->date($untilRaw),
            returnDueBefore: $dueOnly ? $this->dueThreshold() : null,
        );

        $page = Pagination::page($request);
        $pageSize = Pagination::pageSize($request, CurrentUser::get());
        $result = $this->queries->ask(new ListSubrentals($filter, $page, $pageSize));

        $viewData = [
            'entries' => $result->items,
            'search' => $search ?? '',
            'selectedStatus' => $status,
            'statuses' => SubrentalStatus::cases(),
            'suppliers' => $this->sortedSuppliers(),
            'selectedSupplier' => $supplierId ?? '',
            'from' => $fromRaw ?? '',
            'until' => $untilRaw ?? '',
            'dueOnly' => $dueOnly,
            'page' => $result->page,
            'pageSize' => $result->pageSize,
            'totalCount' => $result->totalCount,
            'totalPages' => $result->totalPages(),
            'paginationBaseUrl' => '/fremdanmietungen',
            'paginationQuery' => array_filter([
                'q' => $search ?? '',
                'status' => $statusRaw ?? '',
                'lieferant' => $supplierId ?? '',
                'von' => $fromRaw ?? '',
                'bis' => $untilRaw ?? '',
                'faellig' => $dueOnly ? '1' : '',
            ], static fn ($value) => $value !== ''),
        ];

        if (Pagination::isAjax($request)) {
            echo View::render('subrentals/_table', $viewData);

            return;
        }

        echo View::page('subrentals/index', $viewData, activeNav: 'subrentals', title: 'Fremdanmietungen');
    }

    public function create(Request $request): void
    {
        $old = [];
        $rentalId = $this->nullIfEmpty($request->query('veranstaltung'));
        $supplierId = $this->nullIfEmpty($request->query('lieferant'));
        if ($supplierId !== null) {
            $old['supplier_id'] = $supplierId;
        }
        if ($rentalId !== null) {
            $rental = $this->rentals->findById($rentalId);
            if ($rental !== null) {
                $old['rental_id'] = $rental->id;
                // Rental period = occupied period of the event (pickup until return).
                $old['rent_from'] = $rental->occupiedFrom()->format('Y-m-d');
                $old['rent_until'] = $rental->occupiedUntil()->format('Y-m-d');
                $old['return_due_date'] = $old['rent_until'];
                if ($request->query('fehlmengen') === '1') {
                    $items = [];
                    $shortages = $this->shortages->shortagesForRental($rental);
                    $lastPrices = $supplierId !== null ? $this->lastPrices($supplierId, array_map(static fn ($s) => $s->articleId, $shortages)) : [];
                    foreach ($shortages as $shortage) {
                        $items[] = [
                            'article_id' => $shortage->articleId,
                            'description' => '',
                            'quantity' => (string) $shortage->shortage(),
                            'pricing_mode' => $lastPrices[$shortage->articleId]['pricing_mode'] ?? SubrentalPricingMode::Flat->value,
                            'unit_price' => $lastPrices[$shortage->articleId]['unit_price'] ?? '',
                            'supplier_serials' => '',
                        ];
                    }
                    if ($items !== []) {
                        $old['items'] = $items;
                    }
                }
            }
        }

        $this->renderForm(null, [], $old);
    }

    /**
     * Price and pricing mode of the latest subrental of each article at the
     * supplier (prefill when subrenting shortages from the overbooking overview).
     *
     * @param string[] $articleIds
     * @return array<string, array{unit_price: string, pricing_mode: string}>
     */
    private function lastPrices(string $supplierId, array $articleIds): array
    {
        if ($this->subrentals === null || $articleIds === []) {
            return [];
        }
        $result = [];
        foreach ($this->subrentals->findLatestPositionsForArticles($articleIds, 20) as $articleId => $positions) {
            foreach ($positions as [$subrental, $item]) {
                if ($subrental->supplierId === $supplierId) {
                    $result[$articleId] = ['unit_price' => $item->unitPrice, 'pricing_mode' => $item->pricingMode->value];
                    break;
                }
            }
        }

        return $result;
    }

    public function store(Request $request): void
    {
        $input = $this->inputFromRequest($request, true);

        try {
            $id = $this->commands->dispatch(new CreateSubrental($input));
            Flash::success('Die Fremdanmietung wurde angelegt.');
            Response::redirect('/fremdanmietungen/' . $id);
        } catch (ValidationException $e) {
            $this->renderForm(null, $e->errors(), $this->oldFromInput($input));
        }
    }

    public function show(Request $request): void
    {
        $detail = $this->detail($request->param('id'));
        if ($detail === null) {
            return;
        }

        $supplier = $detail->entry->supplier;
        echo View::page('subrentals/show', [
            'detail' => $detail,
            'defaultRecipient' => $supplier?->email ?? '',
            'pricingModes' => SubrentalPricingMode::cases(),
        ], activeNav: 'subrentals', title: 'Fremdanmietung ' . $detail->entry->subrental->subrentalNumber);
    }

    public function edit(Request $request): void
    {
        $detail = $this->detail($request->param('id'));
        if ($detail === null) {
            return;
        }
        if (!$detail->entry->subrental->isEditable()) {
            Flash::error('Abgeschlossene oder stornierte Fremdanmietungen können nicht mehr bearbeitet werden.');
            Response::redirect('/fremdanmietungen/' . $detail->entry->subrental->id);

            return;
        }

        $this->renderForm($detail, [], []);
    }

    public function update(Request $request): void
    {
        $id = $request->param('id');
        $detail = $this->detail($id);
        if ($detail === null) {
            return;
        }
        $input = $this->inputFromRequest($request, $detail->itemsEditable);

        try {
            $this->commands->dispatch(new UpdateSubrental($id, $input));
            Flash::success('Die Fremdanmietung wurde gespeichert.');
            Response::redirect('/fremdanmietungen/' . $id);
        } catch (ValidationException $e) {
            $this->renderForm($detail, $e->errors(), $this->oldFromInput($input));
        } catch (ConflictException $e) {
            Flash::error($e->getMessage());
            Response::redirect('/fremdanmietungen/' . $id);
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());
        }
    }

    public function destroy(Request $request): void
    {
        $id = $request->param('id');

        try {
            $this->commands->dispatch(new DeleteSubrental($id));
            Flash::success('Die Fremdanmietung wurde gelöscht.');
            Response::redirect('/fremdanmietungen');
        } catch (ConflictException $e) {
            Flash::error($e->getMessage());
            Response::redirect('/fremdanmietungen/' . $id);
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());
        }
    }

    public function markOrdered(Request $request): void
    {
        $this->statusAction($request, new MarkSubrentalOrdered($request->param('id')), 'Die Fremdanmietung wurde als bestellt markiert.');
    }

    public function cancel(Request $request): void
    {
        $this->statusAction($request, new CancelSubrental($request->param('id')), 'Die Fremdanmietung wurde storniert.');
    }

    public function markReceived(Request $request): void
    {
        $this->statusAction($request, new MarkSubrentalReceived($request->param('id')), 'Der Erhalt des gesamten Materials wurde gebucht.');
    }

    public function markReturned(Request $request): void
    {
        $id = $request->param('id');
        try {
            $outstanding = (int) $this->commands->dispatch(new MarkSubrentalReturned($id));
            Flash::success('Die Rückgabe an den Lieferanten wurde gebucht.');
            if ($outstanding > 0) {
                Flash::appendError(sprintf('Achtung: %d Stück sind laut Ausgabe noch nicht vom Kunden zurückgenommen.', $outstanding));
            }
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (ConflictException $e) {
            Flash::error($e->getMessage());
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect('/fremdanmietungen/' . $id);
    }

    public function complete(Request $request): void
    {
        $this->statusAction($request, new CompleteSubrental($request->param('id')), 'Die Fremdanmietung wurde abgeschlossen.');
    }

    /** Partial receipt of one position (item id and quantity come as form fields). */
    public function receiveItem(Request $request): void
    {
        $id = $request->param('id');
        try {
            $this->commands->dispatch(new ReceiveSubrentalItem(
                $request->input('item_id', '') ?? '',
                $request->input('quantity', '') ?? '',
            ));
            Flash::success('Der Wareneingang wurde gebucht.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (ConflictException $e) {
            Flash::error($e->getMessage());
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect('/fremdanmietungen/' . $id);
    }

    /** Partial return of one position to the supplier. */
    public function returnItem(Request $request): void
    {
        $id = $request->param('id');
        try {
            $outstanding = (int) $this->commands->dispatch(new ReturnSubrentalItemToSupplier(
                $request->input('item_id', '') ?? '',
                $request->input('quantity', '') ?? '',
            ));
            Flash::success('Die Rückgabe an den Lieferanten wurde gebucht.');
            if ($outstanding > 0) {
                Flash::appendError(sprintf('Achtung: %d Stück dieser Position sind laut Ausgabe noch nicht vom Kunden zurückgenommen.', $outstanding));
            }
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (ConflictException $e) {
            Flash::error($e->getMessage());
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect('/fremdanmietungen/' . $id);
    }

    public function linkReceipt(Request $request): void
    {
        $id = $request->param('id');
        try {
            $this->commands->dispatch(new LinkSubrentalReceipt(
                $id,
                $request->input('receipt_id', '') ?? '',
                $request->input('actual_cost', '') ?? '',
            ));
            Flash::success('Die Kosten wurden gespeichert.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (ConflictException $e) {
            Flash::error($e->getMessage());
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect('/fremdanmietungen/' . $id);
    }

    public function pdf(Request $request): void
    {
        $detail = $this->detail($request->param('id'));
        if ($detail === null) {
            return;
        }
        $company = $this->queries->ask(new GetCompanySettings());
        $rental = $detail->entry->rental;
        $organizer = $rental !== null && $detail->entry->subrental->directBilling ? $this->customers->findById($rental->customerId) : null;
        $pdf = $this->pdfGenerator->generate($detail, $company, $organizer);

        Response::inlinePdf($pdf, 'Fremdanmietung-' . $detail->entry->subrental->subrentalNumber . '.pdf');
    }

    public function email(Request $request): void
    {
        $id = $request->param('id');
        $recipient = trim($request->input('recipient_email', '') ?? '');
        $note = trim($request->input('note', '') ?? '');

        try {
            $this->commands->dispatch(new EmailSubrentalOrder($id, $recipient, $note !== '' ? $note : null));
            Flash::success(sprintf('Die Bestellung wurde an %s gesendet.', $recipient));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (MailerException $e) {
            Flash::error('Die E-Mail konnte nicht gesendet werden: ' . $e->getMessage());
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect('/fremdanmietungen/' . $id);
    }

    public function settings(Request $request): void
    {
        echo View::page('subrentals/settings', [
            'settings' => $this->settings->get(),
            'errors' => [],
        ], activeNav: 'settings-fremdanmietungen', title: 'Fremdanmietungen');
    }

    public function saveSettings(Request $request): void
    {
        try {
            $this->commands->dispatch(new UpdateSubrentalSettings(
                $request->input('reminder_days_before', '') ?? '',
                ($request->input('push_enabled', '') ?? '') === '1',
            ));
            Flash::success('Die Einstellungen wurden gespeichert.');
            Response::redirect('/einstellungen/fremdanmietungen');
        } catch (ValidationException $e) {
            echo View::page('subrentals/settings', [
                'settings' => $this->settings->get(),
                'errors' => $e->errors(),
            ], activeNav: 'settings-fremdanmietungen', title: 'Fremdanmietungen');
        }
    }

    public function report(Request $request): void
    {
        [$report, $filters] = $this->buildReport($request);

        echo View::page('subrentals/report', [
            'report' => $report,
            'filters' => $filters,
            'categories' => $this->categories->findAll(),
            'suppliers' => $this->sortedSuppliers(),
        ], activeNav: 'subrentals', title: 'Auswertung Fremdanmietungen');
    }

    public function reportCsv(Request $request): void
    {
        [$report] = $this->buildReport($request);

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            Response::serverError();

            return;
        }
        fwrite($handle, "\xEF\xBB\xBF");
        $number = static fn (?float $value, int $decimals = 2): string => $value === null ? '' : number_format($value, $decimals, ',', '');
        fputcsv($handle, [
            'Artikel', 'Kategorie', 'Fremdanmietungen', 'Veranstaltungen', 'Stück', 'Stücktage',
            'Kosten eigene Abrechnung (netto)', 'Kosten Direktabrechnung (netto)', 'Kosten je Stücktag',
            'Einkaufspreis', 'Kosten/Einkaufspreis', 'Break-even (Stücktage)',
        ], ';', '"', '');
        foreach ($report->articleRows as $row) {
            fputcsv($handle, [
                $row->label,
                $row->categoryName ?? '',
                $row->subrentalCount,
                $row->eventCount,
                $row->quantity,
                $row->pieceDays,
                $number($row->ownCost),
                $number($row->directCost),
                $number($row->costPerPieceDay()),
                $number($row->purchasePrice),
                $number($row->purchaseRatio()),
                $number($row->breakEvenPieceDays(), 0),
            ], ';', '"', '');
        }
        foreach ($report->freeTextRows as $row) {
            fputcsv($handle, [
                $row->label . ' (Freitext)',
                '',
                $row->subrentalCount,
                $row->eventCount,
                $row->quantity,
                $row->pieceDays,
                $number($row->ownCost),
                $number($row->directCost),
                $number($row->costPerPieceDay()),
                '', '', '',
            ], ';', '"', '');
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        Response::download($csv, 'Fremdanmietungen-Auswertung-' . $report->from->format('Y-m-d') . '-' . $report->until->format('Y-m-d') . '.csv', 'text/csv; charset=UTF-8');
    }

    /**
     * Creates a catalog article without own stock straight from the subrental
     * form and returns it as JSON for the position's live search.
     */
    public function quickCreateArticle(Request $request): void
    {
        $categoryId = $this->nullIfEmpty($request->input('category_id'));
        try {
            $id = (string) $this->commands->dispatch(new CreateArticle(
                name: trim($request->input('name', '') ?? ''),
                manufacturerId: $request->input('manufacturer_id', '') ?? '',
                prefix: $request->input('prefix', '') ?? '',
                categoryId: $categoryId,
                description: null,
                weightValue: null,
                weightUnit: null,
                dimensions: null,
            ));
        } catch (ValidationException $e) {
            Response::json(['errors' => $e->errors()], 422);

            return;
        }

        $manufacturer = $this->manufacturers->findById($request->input('manufacturer_id', '') ?? '');
        $name = trim($request->input('name', '') ?? '');
        Response::json([
            'id' => $id,
            'label' => trim(($manufacturer?->name ?? '') . ' ' . $name),
        ]);
    }

    // ------------------------------------------------------------------

    private function statusAction(Request $request, CommandInterface $command, string $message): void
    {
        $id = $request->param('id');
        try {
            $this->commands->dispatch($command);
            Flash::success($message);
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (ConflictException $e) {
            Flash::error($e->getMessage());
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect('/fremdanmietungen/' . $id);
    }

    private function detail(string $id): ?SubrentalDetail
    {
        try {
            return $this->queries->ask(new GetSubrental($id));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return null;
        }
    }

    /** @return array{0: SubrentalReport, 1: array<string, string>} */
    private function buildReport(Request $request): array
    {
        $fromRaw = $this->nullIfEmpty($request->query('von'));
        $untilRaw = $this->nullIfEmpty($request->query('bis'));
        $today = new DateTimeImmutable('today');
        $from = $this->date($fromRaw) ?? $today->modify('-12 months')->modify('first day of this month');
        $until = $this->date($untilRaw) ?? $today->modify('last day of this month');
        if ($until < $from) {
            [$from, $until] = [$until, $from];
        }
        $categoryId = $this->nullIfEmpty($request->query('kategorie'));
        $supplierId = $this->nullIfEmpty($request->query('lieferant'));

        $report = $this->queries->ask(new GetSubrentalReport($from, $until, $categoryId, $supplierId));

        return [$report, [
            'von' => $from->format('Y-m-d'),
            'bis' => $until->format('Y-m-d'),
            'kategorie' => $categoryId ?? '',
            'lieferant' => $supplierId ?? '',
        ]];
    }

    private function dueThreshold(): DateTimeImmutable
    {
        $days = $this->settings->get()->reminderDaysBefore;

        return (new DateTimeImmutable('today'))->modify('+' . $days . ' days')->setTime(23, 59, 59);
    }

    /** Suppliers of type "Zumietung" first, then all others, each alphabetically. @return Supplier[] */
    private function sortedSuppliers(): array
    {
        $suppliers = $this->suppliers->findAll();
        usort($suppliers, static function (Supplier $a, Supplier $b): int {
            $aFirst = $a->type === SupplierType::Zumietung ? 0 : 1;
            $bFirst = $b->type === SupplierType::Zumietung ? 0 : 1;

            return [$aFirst, mb_strtolower($a->name)] <=> [$bFirst, mb_strtolower($b->name)];
        });

        return $suppliers;
    }

    /** @param array<string, string> $errors @param array<string, mixed> $old */
    private function renderForm(?SubrentalDetail $detail, array $errors, array $old): void
    {
        $existingItems = [];
        if ($detail !== null) {
            foreach ($detail->entry->items as $view) {
                $existingItems[] = [
                    'id' => $view->item->id,
                    'article_id' => $view->item->articleId ?? '',
                    'article_label' => $view->item->isArticle() ? $view->label : '',
                    'description' => $view->item->isArticle() ? '' : $view->item->description,
                    'quantity' => (string) $view->item->quantity,
                    'pricing_mode' => $view->item->pricingMode->value,
                    'unit_price' => $view->item->unitPrice,
                    'supplier_serials' => $view->item->supplierSerials ?? '',
                ];
            }
        }

        // Labels of articles referenced by old/prefilled rows.
        $items = $old['items'] ?? $existingItems;
        $articleLabels = [];
        foreach ($existingItems as $row) {
            if ($row['article_id'] !== '') {
                $articleLabels[$row['article_id']] = $row['article_label'];
            }
        }
        foreach ($items as $row) {
            $articleId = (string) ($row['article_id'] ?? '');
            if ($articleId !== '' && !isset($articleLabels[$articleId])) {
                $articleLabels[$articleId] = $this->articleLabel($articleId);
            }
        }

        $rentalId = (string) ($old['rental_id'] ?? $detail?->entry->subrental->rentalId ?? '');
        $rentalLabel = null;
        if ($rentalId !== '') {
            $rental = $detail?->entry->rental?->id === $rentalId ? $detail->entry->rental : $this->rentals->findById($rentalId);
            if ($rental !== null) {
                $rentalLabel = sprintf('%s (%s – %s)', $rental->eventName, $rental->startDate->format('d.m.Y'), $rental->endDate->format('d.m.Y'));
            }
        }

        echo View::page('subrentals/form', [
            'detail' => $detail,
            'subrental' => $detail?->entry->subrental,
            'suppliers' => $this->sortedSuppliers(),
            'errors' => $errors,
            'old' => $old,
            'items' => array_values($items),
            'itemsEditable' => $detail === null || $detail->itemsEditable,
            'articleLabels' => $articleLabels,
            'rentalLabel' => $rentalLabel,
            'pricingModes' => SubrentalPricingMode::cases(),
            'manufacturers' => $this->manufacturers->findAll(),
            'categories' => $this->categories->findAll(),
        ], activeNav: 'subrentals', title: $detail !== null ? 'Fremdanmietung bearbeiten' : 'Neue Fremdanmietung');
    }

    private function articleLabel(string $articleId): string
    {
        $article = $this->articles->findById($articleId);
        if ($article === null) {
            return '';
        }
        $manufacturer = $article->manufacturerId !== null ? $this->manufacturers->findById($article->manufacturerId) : null;

        return \App\Domain\Article\ArticleDisplayName::of($article, $manufacturer);
    }

    private function inputFromRequest(Request $request, bool $withItems): SubrentalInput
    {
        return new SubrentalInput(
            supplierId: $request->input('supplier_id', '') ?? '',
            rentalId: $request->input('rental_id', '') ?? '',
            rentFrom: $request->input('rent_from', '') ?? '',
            rentUntil: $request->input('rent_until', '') ?? '',
            returnDueDate: $request->input('return_due_date', '') ?? '',
            returnDueTime: $request->input('return_due_time', '') ?? '',
            directBilling: ($request->input('direct_billing', '') ?? '') === '1',
            extraCosts: $request->input('extra_costs', '') ?? '',
            extraCostsNote: $request->input('extra_costs_note', '') ?? '',
            note: $request->input('note', '') ?? '',
            items: $withItems ? $this->itemsFromRequest($request) : null,
        );
    }

    /** @return list<array{id: string, article_id: string, description: string, quantity: string, pricing_mode: string, unit_price: string, supplier_serials: string}> */
    private function itemsFromRequest(Request $request): array
    {
        $field = static function (Request $request, string $key): array {
            $value = $request->post[$key] ?? [];

            return is_array($value) ? array_values($value) : [];
        };
        $ids = $field($request, 'item_id');
        $articleIds = $field($request, 'article_id');
        $descriptions = $field($request, 'description');
        $quantities = $field($request, 'quantity');
        $modes = $field($request, 'pricing_mode');
        $prices = $field($request, 'unit_price');
        $serials = $field($request, 'supplier_serials');

        $items = [];
        foreach ($quantities as $index => $quantity) {
            $row = [
                'id' => (string) ($ids[$index] ?? ''),
                'article_id' => (string) ($articleIds[$index] ?? ''),
                'description' => trim((string) ($descriptions[$index] ?? '')),
                'quantity' => (string) $quantity,
                'pricing_mode' => (string) ($modes[$index] ?? SubrentalPricingMode::Flat->value),
                'unit_price' => (string) ($prices[$index] ?? ''),
                'supplier_serials' => (string) ($serials[$index] ?? ''),
            ];
            // Skip completely empty rows (added but never filled).
            if ($row['article_id'] === '' && $row['description'] === '' && trim($row['unit_price']) === '') {
                continue;
            }
            $items[] = $row;
        }

        return $items;
    }

    /** @return array<string, mixed> */
    private function oldFromInput(SubrentalInput $input): array
    {
        $old = [
            'supplier_id' => $input->supplierId,
            'rental_id' => $input->rentalId,
            'rent_from' => $input->rentFrom,
            'rent_until' => $input->rentUntil,
            'return_due_date' => $input->returnDueDate,
            'return_due_time' => $input->returnDueTime,
            'direct_billing' => $input->directBilling,
            'extra_costs' => $input->extraCosts,
            'extra_costs_note' => $input->extraCostsNote,
            'note' => $input->note,
        ];
        if ($input->items !== null) {
            $old['items'] = $input->items;
        }

        return $old;
    }

    private function date(?string $value): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false ? $date : null;
    }

    private function nullIfEmpty(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }
}
