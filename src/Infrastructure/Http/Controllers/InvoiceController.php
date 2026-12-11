<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Article\Query\ListArticles;
use App\Application\Manufacturer\Query\ListManufacturers;
use App\Application\Command\CommandBus;
use App\Application\Customer\Query\ListCustomers;
use App\Application\Dunning\Query\ListDunningLevels;
use App\Application\Dunning\Query\ListDunningNoticesForInvoice;
use App\Application\Invoice\Command\CreateInvoice;
use App\Application\Invoice\Command\DeleteInvoice;
use App\Application\Invoice\Command\EmailInvoicePdf;
use App\Application\Invoice\Command\MarkInvoiceCancelled;
use App\Application\Invoice\Command\MarkInvoicePaid;
use App\Application\Invoice\Command\MarkInvoiceSent;
use App\Application\Invoice\Command\SendInvoiceSentViaMessaging;
use App\Application\Invoice\Command\UpdateInvoice;
use App\Application\Invoice\Query\GetInvoice;
use App\Application\Invoice\Query\ListInvoices;
use App\Application\LaborTime\Query\ListLaborTimeArticles;
use App\Application\Query\QueryBus;
use App\Application\Settings\Query\GetCompanySettings;
use App\Application\Settings\Query\GetInvoicePdfSettings;
use App\Application\Settings\Query\GetInvoiceSettings;
use App\Application\Settings\Query\GetLegalSettings;
use App\Application\Settings\Query\GetPdfDesignSettings;
use App\Application\Settings\Query\GetPriceTiers;
use App\Application\Settings\Query\GetPricingSettings;
use App\Domain\Article\ArticleDisplayName;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\Invoice\Invoice;
use App\Domain\Invoice\InvoiceStatus;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Settings\RentalPriceCalculator;
use App\Domain\User\UserRepositoryInterface;
use App\Domain\Venue\VenueRepositoryInterface;
use App\Infrastructure\EInvoice\XRechnungGenerator;
use App\Infrastructure\Http\Auth\CurrentUser;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Pagination;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;
use function App\Infrastructure\Http\t;
use App\Infrastructure\Mail\MailerException;
use App\Infrastructure\Pdf\InvoicePdfGenerator;

final class InvoiceController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly VenueRepositoryInterface $venues,
        private readonly InvoicePdfGenerator $pdfGenerator,
        private readonly XRechnungGenerator $xRechnungGenerator,
        private readonly RentalRepositoryInterface $rentals,
        private readonly CustomerRepositoryInterface $customers,
        private readonly UserRepositoryInterface $users,
        private readonly ?\App\Application\OnlinePayment\InvoicePaymentLinkProvider $paymentLinks = null,
        private readonly ?\App\Domain\TravelCost\TravelCostSectionRepositoryInterface $travelCosts = null,
    ) {
    }

    public function index(Request $request): void
    {
        $search = $request->query('q');
        $statusRaw = $this->nullIfEmpty($request->query('status'));
        $status = $statusRaw !== null ? InvoiceStatus::tryFrom($statusRaw) : null;
        $page = Pagination::page($request);
        $pageSize = Pagination::pageSize($request, CurrentUser::get());

        $result = $this->queries->ask(new ListInvoices($search, $status, $page, $pageSize));

        $viewData = [
            'invoices' => $result->items,
            'search' => $search ?? '',
            'selectedStatus' => $status,
            'statuses' => InvoiceStatus::cases(),
            'page' => $result->page,
            'pageSize' => $result->pageSize,
            'totalCount' => $result->totalCount,
            'totalPages' => $result->totalPages(),
            'paginationBaseUrl' => '/rechnungen',
            'paginationQuery' => array_filter([
                'q' => $search ?? '',
                'status' => $statusRaw ?? '',
            ], static fn ($value) => $value !== ''),
        ];

        if (Pagination::isAjax($request)) {
            echo View::render('invoices/_table', $viewData);

            return;
        }

        echo View::page('invoices/index', $viewData, activeNav: 'invoices', title: t('invoices.title'));
    }

    public function create(Request $request): void
    {
        // "?kunde=<ID>" belegt den Kunden vor (Schnellaktion in der Kundenliste).
        $this->renderForm(null, [], \App\Infrastructure\Http\CustomerPrefill::old($request, $this->queries));
    }

    public function store(Request $request): void
    {
        $command = new CreateInvoice(
            customerId: $request->input('customer_id', '') ?? '',
            startDate: $request->input('start_date', '') ?? '',
            endDate: $request->input('end_date', '') ?? '',
            eventLocation: $request->input('event_location', '') ?? '',
            buyerReference: $request->input('buyer_reference', '') ?? '',
            orderDate: $request->input('order_date', '') ?? '',
            note: $request->input('note', '') ?? '',
            items: $this->itemsFromRequest($request),
            accessoryFlatRateEnabled: $request->input('accessory_flat_rate_enabled') === '1',
            discountType: $this->nullIfEmpty($request->input('discount_type')),
            discountValue: $request->input('discount_value'),
            laborItems: $this->laborItemsFromRequest($request),
            freeTextItems: $this->freeTextItemsFromRequest($request),
            sectionTexts: $this->sectionTextsFromRequest($request),
            closingText: $request->input('closing_text'),
            rentalId: $this->nullIfEmpty($request->input('rental_id')),
            contactId: $this->nullIfEmpty($request->input('contact_id')),
            paymentMethodId: $this->nullIfEmpty($request->input('payment_method_id')),
            bankAccountId: $this->nullIfEmpty($request->input('bank_account_id')),
            flatRateEnabled: $request->input('flat_rate_enabled') === '1',
            flatRateAmount: $request->input('flat_rate_amount'),
            logisticsMethod: $this->nullIfEmpty($request->input('logistics_method')),
            logisticsDate1: $this->nullIfEmpty($request->input('logistics_date1')),
            logisticsDate2: $this->nullIfEmpty($request->input('logistics_date2')),
        );

        try {
            $invoiceId = $this->commands->dispatch($command);
            $this->saveDryHireFlag((string) $invoiceId, $request);
            Flash::success(t('invoices.flash.created'));
            Response::redirect('/rechnungen/' . $invoiceId);
        } catch (ValidationException $e) {
            $this->renderForm(null, $e->errors(), $this->oldFromCommand($command));
        }
    }

    public function show(Request $request): void
    {
        $id = $request->param('id');

        try {
            $detail = $this->queries->ask(new GetInvoice($id));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        $venue = $detail->invoice->venueId !== null ? $this->venues->findById($detail->invoice->venueId) : null;
        $invoiceSettings = $this->queries->ask(new GetInvoiceSettings());
        $dunningNotices = $this->queries->ask(new ListDunningNoticesForInvoice($id));
        $dunningLevels = $this->queries->ask(new ListDunningLevels());
        $linkedRental = $detail->invoice->sourceRentalId !== null ? $this->rentals->findById($detail->invoice->sourceRentalId) : null;
        // Siehe InvoiceDetail::$contact (GetInvoiceHandler) — bereits dort
        // aufgelöst, hier nur noch für die View weitergegeben.
        $selectedContact = $detail->contact;

        echo View::page('invoices/show', [
            'detail' => $detail,
            'venue' => $venue,
            'invoiceSettings' => $invoiceSettings,
            'dunningNotices' => $dunningNotices,
            'dunningLevels' => $dunningLevels,
            'linkedRental' => $linkedRental,
            'selectedContact' => $selectedContact,
            'invoiceCorrections' => $this->queries->ask(new \App\Application\InvoiceCorrection\Query\ListInvoiceCorrections(invoiceId: $id)),
            // Online payment (migration 163): public payment link only for
            // sent invoices, attempts for sent and paid ones.
            'paymentLink' => $detail->invoice->status === \App\Domain\Invoice\InvoiceStatus::Sent
                ? $this->paymentLinks?->publicUrlFor($id, \App\Infrastructure\Http\Origin::current())
                : null,
            'onlinePayments' => $this->paymentLinks !== null && $detail->invoice->isFinalized()
                ? $this->queries->ask(new \App\Application\OnlinePayment\Query\GetInvoiceOnlinePayments($id))
                : [],
            // "Verlauf": audit log of this invoice (migration 195).
            'auditHistory' => $this->queries->ask(new \App\Application\Audit\Query\GetAuditHistory(\App\Domain\Audit\AuditEntityType::INVOICE, $id)),
        ], activeNav: 'invoices', title: t('invoices.page_title.detail'));
    }

    public function edit(Request $request): void
    {
        $id = $request->param('id');

        try {
            $detail = $this->queries->ask(new GetInvoice($id));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        $this->renderForm($detail->invoice, [], [], $detail->invoice->id);
    }

    public function update(Request $request): void
    {
        $id = $request->param('id');

        $command = new UpdateInvoice(
            id: $id,
            customerId: $request->input('customer_id', '') ?? '',
            startDate: $request->input('start_date', '') ?? '',
            endDate: $request->input('end_date', '') ?? '',
            eventLocation: $request->input('event_location', '') ?? '',
            buyerReference: $request->input('buyer_reference', '') ?? '',
            orderDate: $request->input('order_date', '') ?? '',
            note: $request->input('note', '') ?? '',
            items: $this->itemsFromRequest($request),
            accessoryFlatRateEnabled: $request->input('accessory_flat_rate_enabled') === '1',
            discountType: $this->nullIfEmpty($request->input('discount_type')),
            discountValue: $request->input('discount_value'),
            laborItems: $this->laborItemsFromRequest($request),
            freeTextItems: $this->freeTextItemsFromRequest($request),
            sectionTexts: $this->sectionTextsFromRequest($request),
            closingText: $request->input('closing_text'),
            rentalId: $this->nullIfEmpty($request->input('rental_id')),
            contactId: $this->nullIfEmpty($request->input('contact_id')),
            paymentMethodId: $this->nullIfEmpty($request->input('payment_method_id')),
            bankAccountId: $this->nullIfEmpty($request->input('bank_account_id')),
            flatRateEnabled: $request->input('flat_rate_enabled') === '1',
            flatRateAmount: $request->input('flat_rate_amount'),
            logisticsMethod: $this->nullIfEmpty($request->input('logistics_method')),
            logisticsDate1: $this->nullIfEmpty($request->input('logistics_date1')),
            logisticsDate2: $this->nullIfEmpty($request->input('logistics_date2')),
        );

        try {
            $this->commands->dispatch($command);
            $this->saveDryHireFlag($id, $request);
            Flash::success(t('invoices.flash.updated'));
            Response::redirect('/rechnungen/' . $id);
        } catch (ValidationException $e) {
            $detail = $this->queries->ask(new GetInvoice($id));
            $this->renderForm($detail->invoice, $e->errors(), $this->oldFromCommand($command), $id);
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());
        } catch (ConflictException $e) {
            Flash::error($e->getMessage());
            Response::redirect('/rechnungen/' . $id);
        }
    }

    public function destroy(Request $request): void
    {
        $id = $request->param('id');

        try {
            $this->commands->dispatch(new DeleteInvoice($id));
            Flash::success(t('invoices.flash.deleted'));
            Response::redirect('/rechnungen');
        } catch (ConflictException $e) {
            Flash::error($e->getMessage());
            Response::redirect('/rechnungen/' . $id);
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());
        }
    }

    public function markSent(Request $request): void
    {
        $id = $request->param('id');

        try {
            $invoiceNumber = $this->commands->dispatch(new MarkInvoiceSent($id));
            Flash::success(t('invoices.flash.marked_sent', ['number' => (string) $invoiceNumber]));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (ConflictException $e) {
            Flash::error($e->getMessage());
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/rechnungen/' . $id);
    }

    public function markPaid(Request $request): void
    {
        $id = $request->param('id');

        try {
            $this->commands->dispatch(new MarkInvoicePaid($id));
            Flash::success(t('invoices.flash.marked_paid'));
        } catch (ConflictException $e) {
            Flash::error($e->getMessage());
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/rechnungen/' . $id);
    }

    public function markCancelled(Request $request): void
    {
        $id = $request->param('id');

        try {
            $this->commands->dispatch(new MarkInvoiceCancelled($id));
            Flash::success(t('invoices.flash.marked_cancelled'));
        } catch (ConflictException $e) {
            Flash::error($e->getMessage());
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/rechnungen/' . $id);
    }

    public function exportPdf(Request $request): void
    {
        $id = $request->param('id');

        try {
            $detail = $this->queries->ask(new GetInvoice($id));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        $companySettings = $this->queries->ask(new GetCompanySettings());
        $invoiceSettings = $this->queries->ask(new GetInvoiceSettings());
        $legalSettings = $this->queries->ask(new GetLegalSettings());
        $invoicePdfSettings = $this->queries->ask(new GetInvoicePdfSettings());
        $pdfDesignSettings = $this->queries->ask(new GetPdfDesignSettings());
        $layout = $this->queries->ask(new \App\Application\Settings\Query\GetPdfLayoutSettings(\App\Domain\Settings\PdfLayout\PdfDocumentType::Invoice));
        $pdf = $this->pdfGenerator->generate($detail, $companySettings, $invoiceSettings, $legalSettings, $invoicePdfSettings, $pdfDesignSettings, $layout);

        $filename = 'Rechnung-' . ($detail->invoice->invoiceNumber ?? ('Entwurf-' . strtoupper(substr($detail->invoice->id, 0, 8)))) . '.pdf';

        Response::inlinePdf($pdf, $filename);
    }

    /** Lädt das XRechnung-XML herunter — nur für finalisierte (bereits versendete) Rechnungen, siehe XRechnungGenerator. */
    public function exportXRechnung(Request $request): void
    {
        $id = $request->param('id');

        try {
            $detail = $this->queries->ask(new GetInvoice($id));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        if (!$detail->invoice->isFinalized()) {
            Flash::error(t('invoices.flash.xrechnung_not_finalized'));
            Response::redirect('/rechnungen/' . $id);

            return;
        }

        $companySettings = $this->queries->ask(new GetCompanySettings());
        $invoiceSettings = $this->queries->ask(new GetInvoiceSettings());

        try {
            $xml = $this->xRechnungGenerator->generate($detail, $companySettings, $invoiceSettings);
        } catch (ConflictException $e) {
            Flash::error($e->getMessage());
            Response::redirect('/rechnungen/' . $id);

            return;
        }

        $filename = 'Rechnung-' . $detail->invoice->invoiceNumber . '.xml';

        Response::download($xml, $filename, 'application/xml');
    }

    public function emailPdf(Request $request): void
    {
        $id = $request->param('id');
        $recipient = trim($request->input('recipient_email', '') ?? '');
        $note = trim($request->input('note', '') ?? '');

        try {
            $this->commands->dispatch(new EmailInvoicePdf($id, $recipient, $note !== '' ? $note : null));

            // Zusätzlich per Messenger benachrichtigen (WhatsApp/Telegram/Signal,
            // siehe SendInvoiceSentViaMessagingHandler) — rein additiv, ein
            // Fehler dabei darf den bereits erfolgreichen E-Mail-Versand
            // nicht als Fehlschlag erscheinen lassen, daher eigener try/catch.
            try {
                $this->commands->dispatch(new SendInvoiceSentViaMessaging($id));
            } catch (\Throwable $e) {
                // Bewusst ignoriert (siehe Kommentar oben) — bei Bedarf könnte
                // hier künftig geloggt werden.
            }

            Flash::success(t('invoices.flash.pdf_emailed', ['recipient' => $recipient]));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (MailerException $e) {
            Flash::error(t('invoices.flash.email_failed', ['error' => $e->getMessage()]));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/rechnungen/' . $id);
    }

    /** @param array<string, string> $errors @param array<string, mixed> $old */
    private function renderForm(?Invoice $invoice, array $errors, array $old, ?string $editingId = null): void
    {
        $customers = $this->queries->ask(new ListCustomers())->items;
        $venues = $this->venues->findAll();
        $articles = $this->queries->ask(new ListArticles(onlyActive: true))->items;
        $priceTiers = $this->queries->ask(new GetPriceTiers());
        $pricingSettings = $this->queries->ask(new GetPricingSettings());

        // Siehe OfferController::renderForm() für die identische
        // Begründung dieses Musters (Preisvorschlag rein clientseitig,
        // ohne zusätzlichen AJAX-Roundtrip).
        $priceSuggestions = RentalPriceCalculator::calculate('1', $priceTiers);

        $laborArticles = $this->queries->ask(new ListLaborTimeArticles());

        // Für die Mitarbeiter-Auswahl je Arbeitszeit-Position (siehe
        // invoices/form.php) — ungepaginiert, da alle Optionen auf einmal
        // in der Auswahlliste gebraucht werden (siehe
        // UserRepositoryInterface::findAllActive()).
        $users = $this->users->findAllActive();

        // Für die clientseitige Live-Vorschau der Gesamtsumme im Formular
        // (siehe invoices/form.php): identisches Fallback-Muster wie
        // InvoiceDetail::totals() — der gesnapshotete Wert der Rechnung hat
        // Vorrang, sonst greift der aktuelle InvoiceSettings-Wert als
        // Vorschau (bei einer neuen Rechnung ist $invoice noch null, macht
        // hier also ausschließlich den Einstellungswert sichtbar).
        $invoiceSettings = $this->queries->ask(new GetInvoiceSettings());
        $isSmallBusinessPreview = $invoice !== null
            ? ($invoice->isSmallBusiness ?? $invoiceSettings->isSmallBusiness)
            : $invoiceSettings->isSmallBusiness;
        $vatRatePercentPreview = $invoice !== null
            ? $invoice->effectiveVatRatePercent($invoiceSettings->vatRatePercent)
            : $invoiceSettings->vatRatePercent;

        $existingItems = [];
        $existingLaborItems = [];
        $existingFreeTextItems = [];
        $existingSectionTexts = [];
        if ($invoice !== null) {
            $detail = $this->queries->ask(new GetInvoice($invoice->id));
            foreach ($detail->items as $entry) {
                $existingItems[] = [
                    'article_id' => $entry->item->articleId,
                    'quantity' => $entry->item->quantity,
                    'unit_price' => $entry->item->unitPricePerDay,
                    'line_note' => $entry->item->lineNote ?? '',
                    'sort_order' => $entry->item->sortOrder,
                    'is_rental_item' => $entry->item->isRentalItem ? '1' : '0',
                ];
            }
            foreach ($detail->laborItems as $entry) {
                $existingLaborItems[] = [
                    'labor_article_id' => $entry->item->laborTimeArticleId,
                    'labor_user_id' => $entry->item->userId ?? '',
                    'hours' => $entry->item->hours,
                    'labor_billing_unit' => $entry->item->billingUnit->value,
                ];
            }
            foreach ($detail->freeTextItems as $item) {
                $existingFreeTextItems[] = [
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unitPrice,
                    'sort_order' => $item->sortOrder,
                    'set_id' => $item->setId ?? '',
                    'set_upgrade_id' => $item->setUpgradeId ?? '',
                ];
            }
            foreach ($detail->sectionTexts as $sectionText) {
                $existingSectionTexts[] = [
                    'heading' => $sectionText->heading,
                    'sort_order' => $sectionText->sortOrder,
                ];
            }
        }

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

        // Anzeige-Label der verknüpften Veranstaltung (siehe
        // Invoice::$sourceRentalId/RentalController::search() für das
        // identische Label-Format) für die Vorbelegung der Live-Suche im
        // Formular (siehe invoices/form.php).
        $selectedRentalId = $invoice?->sourceRentalId;
        $selectedRentalLabel = null;
        if ($selectedRentalId !== null) {
            $rental = $this->rentals->findById($selectedRentalId);
            $rentalCustomer = $rental !== null ? $this->customers->findById($rental->customerId) : null;
            if ($rental !== null && $rentalCustomer !== null) {
                $selectedRentalLabel = sprintf(
                    '%s – %s (%s – %s)',
                    $rental->eventName,
                    $rentalCustomer->displayName(),
                    $rental->startDate->format('d.m.Y'),
                    $rental->endDate->format('d.m.Y'),
                );
            }
        }

        // Ansprechpartner-Auswahl (Migration 104): Vorbelegung für das
        // Formular-Dropdown — siehe invoices/form.php, das die Liste der
        // Ansprechpartner des aktuell gewählten Kunden per
        // CustomerController::contacts() nachlädt, hier aber (wie bei
        // $selectedRentalId/-Label oben) bereits serverseitig vorbelegt.
        $selectedContactId = $invoice?->contactId;

        // Zahlungsart-/Bankkonto-Auswahl (Migrationen 105/106): leere Auswahl
        // = jeweiliger Standard, siehe PaymentSelection.
        $paymentMethods = $this->queries->ask(new \App\Application\Settings\Query\ListPaymentMethods());
        $bankAccounts = $this->queries->ask(new \App\Application\Settings\Query\ListBankAccounts());

        echo View::page('invoices/form', [
            'invoice' => $invoice,
            'customers' => $customers,
            'venues' => $venues,
            'articles' => $articles,
            'articleDisplayNames' => $articleDisplayNames,
            'tierMultipliers' => $priceSuggestions,
            'errors' => $errors,
            'old' => $old,
            'editingId' => $editingId,
            // Travel costs of a tour (migration 182) are edited on their own page; the live total adds them.
            'travelCostTotal' => $editingId !== null ? ($this->travelCosts?->findFor(\App\Domain\TravelCost\TravelCostDocumentType::Invoice, $editingId)?->total() ?? 0.0) : 0.0,
            'existingItems' => $existingItems,
            'pricingSettings' => $pricingSettings,
            'laborArticles' => $laborArticles,
            'users' => $users,
            'existingLaborItems' => $existingLaborItems,
            'existingFreeTextItems' => $existingFreeTextItems,
            'existingSectionTexts' => $existingSectionTexts,
            'isSmallBusinessPreview' => $isSmallBusinessPreview,
            'vatRatePercentPreview' => $vatRatePercentPreview,
            'selectedRentalId' => $selectedRentalId,
            'selectedRentalLabel' => $selectedRentalLabel,
            'selectedContactId' => $selectedContactId,
            'paymentMethods' => $paymentMethods,
            'selectedPaymentMethodId' => $invoice?->paymentMethodId,
            'bankAccounts' => $bankAccounts,
            'selectedBankAccountId' => $invoice?->bankAccountId,
        ], activeNav: 'invoices', title: $invoice !== null ? t('invoices.edit') : t('invoices.new'));
    }

    /** @return array<int, array{article_id: string, quantity: string, unit_price: string, line_note: string, sort_order: string, is_rental_item: string}> */
    private function itemsFromRequest(Request $request): array
    {
        $articleIds = $request->post['article_id'] ?? [];
        $quantities = $request->post['quantity'] ?? [];
        $unitPrices = $request->post['unit_price'] ?? [];
        $lineNotes = $request->post['line_note'] ?? [];
        $sortOrders = $request->post['sort_order'] ?? [];
        // One hidden value per row (see invoices/form.php, mirrored from the
        // unnamed checkbox): "1" = rental item (default), "0" = sale/other.
        // Must stay aligned with article_id[] by index, so the form must never
        // submit a bare checkbox here (unchecked ones would be dropped and
        // shift the flags), see ValidatesInvoiceInput::validateInvoiceInput().
        $isRentalItems = $request->post['is_rental_item'] ?? [];

        if (!is_array($articleIds)) {
            return [];
        }

        $items = [];
        foreach ($articleIds as $index => $articleId) {
            $items[] = [
                'article_id' => (string) $articleId,
                'quantity' => (string) ($quantities[$index] ?? ''),
                'unit_price' => (string) ($unitPrices[$index] ?? ''),
                'line_note' => (string) ($lineNotes[$index] ?? ''),
                'sort_order' => (string) ($sortOrders[$index] ?? $index),
                'is_rental_item' => (string) ($isRentalItems[$index] ?? '0'),
            ];
        }

        return $items;
    }

    /** @return array<int, array{description: string, quantity: string, unit_price: string, sort_order: string}> */
    private function freeTextItemsFromRequest(Request $request): array
    {
        $descriptions = $request->post['free_text_description'] ?? [];
        $quantities = $request->post['free_text_quantity'] ?? [];
        $unitPrices = $request->post['free_text_unit_price'] ?? [];
        // Sets (Migration 113)
        $setIds = $request->post['free_text_set_id'] ?? [];
        $setUpgradeIds = $request->post['free_text_set_upgrade_id'] ?? [];
        $sortOrders = $request->post['free_text_sort_order'] ?? [];

        if (!is_array($descriptions)) {
            return [];
        }

        $items = [];
        foreach ($descriptions as $index => $description) {
            $items[] = [
                'description' => (string) $description,
                'quantity' => (string) ($quantities[$index] ?? '1'),
                'unit_price' => (string) ($unitPrices[$index] ?? '0'),
                'sort_order' => (string) ($sortOrders[$index] ?? (1000 + $index)),
                'set_id' => (string) ($setIds[$index] ?? ''),
                'set_upgrade_id' => (string) ($setUpgradeIds[$index] ?? ''),
            ];
        }

        return $items;
    }

    /** @return array<int, array{heading: string, sort_order: string}> */
    private function sectionTextsFromRequest(Request $request): array
    {
        $headings = $request->post['section_heading'] ?? [];
        $sortOrders = $request->post['section_sort_order'] ?? [];

        if (!is_array($headings)) {
            return [];
        }

        $items = [];
        foreach ($headings as $index => $heading) {
            $items[] = [
                'heading' => (string) $heading,
                'sort_order' => (string) ($sortOrders[$index] ?? (2000 + $index)),
            ];
        }

        return $items;
    }

    /** @return array<int, array{labor_article_id: string, labor_user_id: string, hours: string, labor_billing_unit: string}> */
    private function laborItemsFromRequest(Request $request): array
    {
        $laborArticleIds = $request->post['labor_article_id'] ?? [];
        $laborUserIds = $request->post['labor_user_id'] ?? [];
        $hoursValues = $request->post['hours'] ?? [];
        $billingUnits = $request->post['labor_billing_unit'] ?? [];

        if (!is_array($laborArticleIds)) {
            return [];
        }

        $items = [];
        foreach ($laborArticleIds as $index => $laborArticleId) {
            $items[] = [
                'labor_article_id' => (string) $laborArticleId,
                'labor_user_id' => (string) ($laborUserIds[$index] ?? ''),
                'hours' => (string) ($hoursValues[$index] ?? ''),
                'labor_billing_unit' => (string) ($billingUnits[$index] ?? ''),
            ];
        }

        return $items;
    }

    /** @return array<string, mixed> */
    private function oldFromCommand(CreateInvoice|UpdateInvoice $command): array
    {
        return [
            'customer_id' => $command->customerId,
            'start_date' => $command->startDate,
            'end_date' => $command->endDate,
            'event_location' => $command->eventLocation,
            'buyer_reference' => $command->buyerReference,
            'order_date' => $command->orderDate,
            'note' => $command->note,
            'items' => $command->items,
            'accessory_flat_rate_enabled' => $command->accessoryFlatRateEnabled ? '1' : '',
            'discount_type' => $command->discountType ?? '',
            'discount_value' => $command->discountValue ?? '',
            'labor_items' => $command->laborItems,
            'free_text_items' => $command->freeTextItems,
            'section_texts' => $command->sectionTexts,
            'closing_text' => $command->closingText ?? '',
            'rental_id' => $command->rentalId ?? '',
            'contact_id' => $command->contactId ?? '',
            'payment_method_id' => $command->paymentMethodId ?? '',
            'bank_account_id' => $command->bankAccountId ?? '',
            'flat_rate_enabled' => $command->flatRateEnabled ? '1' : '',
            'flat_rate_amount' => $command->flatRateAmount ?? '',
            'logistics_method' => $command->logisticsMethod ?? '',
            'logistics_date1' => $command->logisticsDate1 ?? '',
            'logistics_date2' => $command->logisticsDate2 ?? '',
        ];
    }

    private function nullIfEmpty(?string $value): ?string
    {
        return $value === null || $value === '' ? null : $value;
    }

    /** Dry-Hire-Kennzeichen des Dokuments (Migration 142) – nur wenn die Checkbox im Formular war. */
    private function saveDryHireFlag(string $documentId, Request $request): void
    {
        if ($request->input('dry_hire_section') === '1') {
            $this->commands->dispatch(new \App\Application\DryHire\Command\SetDocumentDryHire('invoice', $documentId, $request->input('dry_hire') === '1'));
        }
    }

}
