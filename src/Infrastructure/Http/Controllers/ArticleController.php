<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Article\Command\AddArticleAccessory;
use App\Application\Article\Command\AddArticleAdImageToGallery;
use App\Application\Article\Command\AddArticleImage;
use App\Application\Article\Command\AddArticlePreIssueCheck;
use App\Application\Article\Command\AddFirmwareVersion;
use App\Application\Article\Command\AddInventoryNumber;
use App\Application\Article\Command\CreateArticle;
use App\Application\Article\Command\DeleteArticle;
use App\Application\Article\Command\DeleteArticleAccessory;
use App\Application\Article\Command\DeleteArticleAdImage;
use App\Application\Article\Command\DeleteArticleImage;
use App\Application\Article\Command\SetArticleDocumentImage;
use App\Application\Article\Command\DeleteArticlePreIssueCheck;
use App\Application\Article\Command\GenerateArticleAdImage;
use App\Application\Article\Command\RefineArticleAdImage;
use App\Application\NoticeDocument\Command\RemoveNoticeDocumentFromArticle;
use App\Application\NoticeDocument\Command\UploadNoticeDocument;
use App\Application\Article\Command\DeleteFirmwareVersion;
use App\Application\Article\Command\DeleteInventoryNumber;
use App\Application\Article\Command\SetArticleActive;
use App\Application\Article\Command\SetArticleChannelEnabled;
use App\Application\Article\Command\SyncArticleChannel;
use App\Application\Article\Command\UpdateArticle;
use App\Application\Article\Command\UpdateArticleAccessory;
use App\Application\Article\Command\UpdateArticlePreIssueCheck;
use App\Application\Article\Command\UpdateInventoryNumber;
use App\Application\Article\Query\GetArticle;
use App\Application\Article\Query\ListArticles;
use App\Application\Article\Query\ArticleListItem;
use App\Application\Article\Query\ListArticlesForDisplay;
use App\Domain\Article\ArticleDisplayName;
use App\Application\Category\Query\ListCategories;
use App\Application\Command\CommandBus;
use App\Application\Manufacturer\Query\ListManufacturers;
use App\Application\Query\QueryBus;
use App\Application\Receipt\Query\ListReceipts;
use App\Application\Rental\Query\GetArticleAvailability;
use App\Application\Rental\Query\ListRentalsForArticle;
use App\Application\Sale\Command\SellArticleFromStock;
use App\Application\Settings\Query\GetPriceTiers;
use App\Application\Settings\Query\GetPricingSettings;
use App\Application\Supplier\Query\ListSuppliers;
use App\Domain\Article\ChannelSyncStatus;
use App\Domain\Article\SalesChannel;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Settings\RentalPriceCalculator;
use App\Domain\Stock\SaleStockLotRepositoryInterface;
use App\Infrastructure\Csv\PriceListCsvExporter;
use App\Infrastructure\FileStorage\LocalFileStorage;
use App\Infrastructure\Http\Auth\CurrentUser;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\MonthGridBuilder;
use App\Infrastructure\Http\Pagination;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;
use function App\Infrastructure\Http\t;
use App\Infrastructure\Pdf\PriceListPdfGenerator;

final class ArticleController
{
    /** Upper limit for creating several inventory numbers in one go. */
    public const MAX_INVENTORY_BATCH = 50;

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly LocalFileStorage $fileStorage,
        private readonly PriceListPdfGenerator $priceListPdfGenerator,
        private readonly PriceListCsvExporter $priceListCsvExporter,
        private readonly SaleStockLotRepositoryInterface $stockLots,
        private readonly CustomerRepositoryInterface $customers,
        // Bundles (Migration 107): Bestandteile fürs Formular/die Detailseite.
        private readonly ?\App\Domain\Article\ArticleBundleComponentRepositoryInterface $bundleComponents = null,
        // Inspections (migration 190): assigned inspection types of the article.
        private readonly ?\App\Domain\Inspection\InspectionTypeRepositoryInterface $inspectionTypes = null,
        private readonly ?\App\Domain\Inspection\InspectionAssignmentRepositoryInterface $inspectionAssignments = null,
    ) {
    }

    /**
     * Inspections (migration 190): names of the assigned inspection types.
     *
     * @param string[] $articleIds
     * @return array<string, string[]> article id => type names (with interval if article specific)
     */
    private function inspectionTypeNames(array $articleIds): array
    {
        if ($this->inspectionTypes === null || $this->inspectionAssignments === null || $articleIds === []) {
            return [];
        }
        $names = [];
        foreach ($this->inspectionTypes->findAll() as $type) {
            $names[$type->id] = $type->name;
        }
        $result = [];
        foreach ($this->inspectionAssignments->forArticles($articleIds) as $articleId => $assignments) {
            foreach ($assignments as $typeId => $interval) {
                if (isset($names[$typeId])) {
                    $result[$articleId][] = $names[$typeId] . ($interval !== null ? ' (' . \App\Domain\Inspection\InspectionType::formatInterval($interval) . ')' : '');
                }
            }
        }

        return $result;
    }

    /** Exportiert die Preisliste (abrechenbare Artikel × Einsatztage-Staffelung) als PDF-Download. */
    public function exportPriceListPdf(Request $request): void
    {
        $articles = $this->billableArticlesForPriceList();
        $tiers = $this->queries->ask(new GetPriceTiers());
        $layout = $this->queries->ask(new \App\Application\Settings\Query\GetPdfLayoutSettings(\App\Domain\Settings\PdfLayout\PdfDocumentType::PriceList));
        $pricingSettings = $this->queries->ask(new GetPricingSettings());

        $companySettings = $this->queries->ask(new \App\Application\Settings\Query\GetCompanySettings());

        // Exporteinstellungen aus dem Modal in der Artikelliste (Nutzerwunsch):
        // Sortierung alphabetisch oder nach Kategorie gruppiert, optional
        // Artikelbilder und Kurztexte.
        $pdf = $this->priceListPdfGenerator->generate(
            $articles,
            $tiers,
            $layout,
            $pricingSettings->priceRoundingStep,
            $pricingSettings->priceRoundingDirection,
            $companySettings,
            groupByCategory: $request->query('sort') === 'category',
            withImages: $request->query('images') === '1',
            withShortTexts: $request->query('short_texts') === '1',
        );

        Response::inlinePdf($pdf, 'Preisliste.pdf');
    }

    /** Exportiert dieselbe Preisliste als CSV-Download (siehe exportPriceListPdf). */
    public function exportPriceListCsv(Request $request): void
    {
        $articles = $this->billableArticlesForPriceList();
        $tiers = $this->queries->ask(new GetPriceTiers());
        $pricingSettings = $this->queries->ask(new GetPricingSettings());

        $csv = $this->priceListCsvExporter->generate($articles, $tiers, $pricingSettings->priceRoundingStep, $pricingSettings->priceRoundingDirection);

        Response::download($csv, 'Preisliste.csv', 'text/csv; charset=UTF-8');
    }

    /**
     * @return \App\Application\Article\Query\ArticleListItem[] alphabetisch (nach
     *         "Hersteller Artikelbezeichnung", siehe ArticleDisplayName) sortierte,
     *         aktive, abrechenbare Artikel mit aufgelöstem Hersteller
     */
    private function billableArticlesForPriceList(): array
    {
        $items = $this->queries->ask(new ListArticlesForDisplay(onlyActive: true))->items;

        // Nicht einzeln vermietbare Artikel (nur im Bundle, Migration 107)
        // gehören nicht in die Preisliste — das Bundle selbst steht dort.
        $billable = array_values(array_filter($items, static fn ($item) => $item->article->isBillable && $item->article->isRentableIndividually));
        usort($billable, static fn ($a, $b) => \App\Domain\Article\ArticleDisplayName::of($a->article, $a->manufacturer) <=> \App\Domain\Article\ArticleDisplayName::of($b->article, $b->manufacturer));

        return $billable;
    }

    /**
     * Liefert ein Artikelbild aus. Bilder liegen bewusst außerhalb von public/,
     * damit der Zugriff konsistent über die Anwendung läuft (siehe auch RMA-Dokumente).
     */
    public function showImage(Request $request): void
    {
        $articleId = $request->param('id');
        $filename = $request->param('filename');
        $imagePath = $articleId . '/' . $filename;

        try {
            $detail = $this->queries->ask(new GetArticle($articleId));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        $match = null;
        foreach ($detail->article->images as $image) {
            if ($image->filePath === $imagePath) {
                $match = $image;
            }
        }

        if ($match === null) {
            Response::notFound('Bild wurde nicht gefunden.');

            return;
        }

        $absolutePath = $this->fileStorage->absolutePath('articles', $match->filePath);
        $mimeType = function_exists('mime_content_type') ? (mime_content_type($absolutePath) ?: 'application/octet-stream') : 'application/octet-stream';

        Response::file($absolutePath, basename($match->filePath), $mimeType);
    }

    /**
     * JSON-Live-Suche für die Artikelauswahl in den Positionszeilen von
     * Angebots-/Rechnungs-/Auftragsbestätigungsformularen (siehe
     * App\Infrastructure\Http\renderLiveSearchField()). Nutzt denselben
     * zentralen Use Case wie index() (inkl. aufgelöstem Herstellernamen,
     * siehe ArticleDisplayName), aber mit `onlyActive: true` (identisch zum
     * bisherigen Verhalten der ersetzten `<select>`-Dropdowns, die ebenfalls
     * nur aktive Artikel anboten). `null`-Permission im zugehörigen
     * `$auth->guard()`-Aufruf aus demselben Grund wie bei
     * CustomerController::search().
     */
    public function search(Request $request): void
    {
        $search = $request->query('q');
        // Allgemeine Artikelsuche (Einkauf, Verkaufspositionen, Bundle-
        // Bestandteile …): Bundles haben keinen physischen Bestand und werden
        // hier ausgeblendet (Migration 107).
        $page = max(1, (int) ($request->query('seite') ?? 1));
        $result = $this->queries->ask(new ListArticlesForDisplay($search, null, null, $page, 20, onlyActive: true, excludeBundles: true));

        Response::json(self::liveSearchResponse($result));
    }

    /**
     * Artikelsuche für Miet-Positionen (Angebote, Auftragsbestätigungen,
     * Rechnungen): enthält Bundles, blendet aber nicht einzeln vermietbare
     * Artikel aus (Migration 107) — diese sind nur über ihr Bundle wählbar.
     */
    public function searchForRental(Request $request): void
    {
        $search = $request->query('q');
        $page = max(1, (int) ($request->query('seite') ?? 1));
        $result = $this->queries->ask(new ListArticlesForDisplay($search, null, null, $page, 20, onlyActive: true, onlyRentableIndividually: true));

        Response::json(self::liveSearchResponse($result));
    }

    /**
     * Antwort der Live-Suche: 20 Treffer je Seite plus Gesamtzahl, damit das
     * Feld weitere Treffer nachladen kann (public/assets/js/live-search.js,
     * Nutzerhinweis „nicht alle Artikel werden angezeigt“).
     *
     * @return array<string, mixed>
     */
    private static function liveSearchResponse(\App\Application\Common\PaginatedResult $result): array
    {
        return [
            'items' => array_map(self::toPickerItem(...), $result->items),
            'page' => $result->page,
            'totalCount' => $result->totalCount,
            'hasMore' => $result->page < $result->totalPages(),
        ];
    }

    /**
     * JSON-Listing für das Mehrfachauswahl-Modal ("mehrere Artikel auf
     * einmal hinzufügen", siehe public/assets/js/article-picker.js) in
     * Angebots-/Rechnungs-/Auftragsbestätigungsformularen. Im Unterschied
     * zu search() (Live-Suche einer einzelnen Zeile, feste 20 Treffer ohne
     * Paginierung) liefert dieser Endpunkt paginierte Seiten, da hier der
     * komplette Artikelkatalog durchblätterbar sein soll, nicht nur die
     * besten Treffer. Nutzt denselben Use Case und dieselbe `onlyActive:
     * true`-Einschränkung wie search(); `null`-Permission aus demselben
     * Grund (jeder Benutzer, der ein Dokument mit Artikelpositionen
     * anlegen darf, muss den Picker nutzen können).
     */
    public function picker(Request $request): void
    {
        $search = $this->nullIfEmpty($request->query('q'));
        $page = max(1, (int) ($request->query('seite') ?? 1));
        // Mehrfachfilter Hersteller/Kategorie (kommagetrennte IDs, siehe
        // article-picker.js).
        $manufacturerIds = $this->idListFromQuery($request->query('hersteller'));
        $categoryIds = $this->idListFromQuery($request->query('kategorien'));
        $result = $this->queries->ask(new ListArticlesForDisplay($search, null, null, $page, 20, onlyActive: true, manufacturerIds: $manufacturerIds, categoryIds: $categoryIds, onlyRentableIndividually: true));

        $response = [
            'items' => array_map(self::toPickerItem(...), $result->items),
            'page' => $result->page,
            'totalPages' => $result->totalPages(),
            'totalCount' => $result->totalCount,
        ];

        // Filteroptionen nur auf Anfrage (einmal beim Öffnen des Modals),
        // damit die drei Dokumentformulare dafür keine eigenen Daten an
        // renderArticlePickerModal() durchreichen müssen.
        if ($request->query('optionen') === '1') {
            $response['manufacturers'] = array_map(
                static fn ($manufacturer) => ['id' => $manufacturer->id, 'label' => $manufacturer->name],
                $this->queries->ask(new ListManufacturers())
            );
            $response['categories'] = self::categoryOptions($this->queries->ask(new ListCategories()));
        }

        Response::json($response);
    }

    /** @return string[] */
    private function idListFromQuery(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $raw)), static fn (string $id) => $id !== ''));
    }

    /**
     * Kategorien als flache, nach Pfad sortierte Liste ("Ton › Mikrofone"),
     * damit Unterkategorien im Filter eindeutig erkennbar sind.
     *
     * @param \App\Domain\Category\Category[] $categories
     * @return list<array{id: string, label: string}>
     */
    private static function categoryOptions(array $categories): array
    {
        $byId = [];
        foreach ($categories as $category) {
            $byId[$category->id] = $category;
        }

        $options = [];
        foreach ($categories as $category) {
            $path = [$category->name];
            $parentId = $category->parentId;
            $guard = 0;
            while ($parentId !== null && isset($byId[$parentId]) && $guard++ < 20) {
                array_unshift($path, $byId[$parentId]->name);
                $parentId = $byId[$parentId]->parentId;
            }
            $options[] = ['id' => $category->id, 'label' => implode(' › ', $path)];
        }
        usort($options, static fn (array $a, array $b) => strcasecmp($a['label'], $b['label']));

        return $options;
    }

    /** Gemeinsame JSON-Form für search() und picker() (id/label/sublabel). */
    private static function toPickerItem(ArticleListItem $item): array
    {
        $sublabel = $item->article->isBillable && $item->article->dailyRentalPrice !== null
            ? number_format((float) $item->article->dailyRentalPrice, 2, ',', '.') . ' € / Tag'
            : null;

        if ($item->article->isBundle) {
            $sublabel = 'Bundle' . ($sublabel !== null ? ' · ' . $sublabel : '');
        }

        return [
            'id' => $item->article->id,
            'label' => ArticleDisplayName::of($item->article, $item->manufacturer),
            'sublabel' => $sublabel,
        ];
    }

    public function index(Request $request): void
    {
        $search = $request->query('q');
        $manufacturerId = $this->nullIfEmpty($request->query('hersteller'));
        $categoryId = $this->nullIfEmpty($request->query('kategorie'));
        $page = Pagination::page($request);
        $pageSize = Pagination::pageSize($request, CurrentUser::get());

        // ListArticlesForDisplay ist der zentrale Use Case für "Artikelliste
        // mit aufgelöstem Hersteller/Kategorie" — dieselbe Anlaufstelle, die
        // auch die REST-API (ArticleApiController::index) nutzt.
        $result = $this->queries->ask(new ListArticlesForDisplay($search, $manufacturerId, $categoryId, $page, $pageSize));
        // Volle Listen weiterhin separat für die Filter-Dropdowns (nicht nur
        // die auf der aktuellen Seite vorkommenden Hersteller/Kategorien).
        $manufacturers = $this->queries->ask(new ListManufacturers());
        $categories = $this->queries->ask(new ListCategories());

        $viewData = [
            // "+ Neue Leitung" nur, wenn es die Kategorie "Leitungen" gibt (Migration 125).
            'hasCableCategory' => $this->queries->ask(new \App\Application\Category\Query\GetCableCategoryId()) !== null,
            // "+ Neue digitale Stagebox" nur mit Kategorie "Digitale Stagebox" (Migration 152).
            'hasDigitalStageboxCategory' => $this->queries->ask(new \App\Application\Category\Query\GetDigitalStageboxCategoryId()) !== null,
            // "New article > Mixing console" only with category "Tonmischpult" (migration 154).
            'hasMixingConsoleCategory' => $this->queries->ask(new \App\Application\Category\Query\GetMixingConsoleCategoryId()) !== null,
            // "New article > Analog multicore" only if a multicore cable type exists (migration 157).
            'hasAnalogMulticoreCableType' => $this->firstAnalogMulticoreCableTypeId() !== null,
            'articles' => $result->items,
            // Inspections (migration 190): names of the assigned inspection types per article.
            'articleInspectionTypeNames' => $this->inspectionTypeNames(array_map(static fn ($item) => $item->article->id, $result->items)),
            'manufacturers' => $manufacturers,
            'categories' => $categories,
            'search' => $search ?? '',
            'selectedManufacturerId' => $manufacturerId,
            'selectedCategoryId' => $categoryId,
            'page' => $result->page,
            'pageSize' => $result->pageSize,
            'totalCount' => $result->totalCount,
            'totalPages' => $result->totalPages(),
            'paginationBaseUrl' => '/artikel',
            'paginationQuery' => array_filter([
                'q' => $search ?? '',
                'hersteller' => $manufacturerId ?? '',
                'kategorie' => $categoryId ?? '',
            ], static fn ($value) => $value !== ''),
        ];

        if (Pagination::isAjax($request)) {
            echo View::render('articles/_table', $viewData);

            return;
        }

        echo View::page('articles/index', $viewData, activeNav: 'articles', title: t('articles.title'));
    }

    public function create(Request $request): void
    {
        // "+ Neuer Stromverteiler" / "+ Neue Leitung" in der Artikelliste: Kategorie
        // und damit der passende Abschnitt vorausgewählt (Migrationen 117/125).
        $presetCategoryId = match (true) {
            $request->query('stromverteiler') === '1' => $this->queries->ask(new \App\Application\Category\Query\GetPowerDistributorCategoryId()),
            $request->query('leitung') === '1' => $this->queries->ask(new \App\Application\Category\Query\GetCableCategoryId()),
            $request->query('stagebox') === '1' => $this->queries->ask(new \App\Application\Category\Query\GetDigitalStageboxCategoryId()),
            $request->query('mischpult') === '1' => $this->queries->ask(new \App\Application\Category\Query\GetMixingConsoleCategoryId()),
            $request->query('multicore') === '1' => $this->queries->ask(new \App\Application\Category\Query\GetCableCategoryId()),
            default => null,
        };
        $preset = $presetCategoryId !== null ? ['category_id' => $presetCategoryId] : [];
        // "New article > Analog multicore" (migration 157): cable form with the first multicore cable type preselected.
        if ($presetCategoryId !== null && $request->query('multicore') === '1') {
            $multicoreTypeId = $this->firstAnalogMulticoreCableTypeId();
            if ($multicoreTypeId !== null) {
                $preset['cable_type_id'] = $multicoreTypeId;
            }
        }
        $this->renderForm(null, [], $preset);
    }

    /**
     * Artikel duplizieren (Nutzerwunsch): Anlageformular mit allen Angaben
     * des Artikels (inkl. Bundle-Bestandteilen, Stromverteiler- und
     * Leitungsangaben), aber als NEUER Artikel. Präfix bleibt leer (muss je
     * Hersteller eindeutig sein), der Name bekommt „(Kopie)“. Zubehör und
     * Vor-Ausgabe-Checks kopiert store() nach dem Anlegen (duplicate_of).
     */
    public function duplicate(Request $request): void
    {
        try {
            $detail = $this->queries->ask(new GetArticle($request->param('id')));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        $this->renderForm($detail->article, [], ['name' => $detail->article->name . ' (Kopie)', 'prefix' => '']);
    }

    /** Zubehör und Vor-Ausgabe-Checks des Quellartikels auf den neuen Artikel übertragen. */
    private function copyArticleExtras(string $sourceId, string $targetId): void
    {
        try {
            $source = $this->queries->ask(new GetArticle($sourceId));
        } catch (NotFoundException) {
            return;
        }
        foreach ($source->accessories as $accessory) {
            try {
                $this->commands->dispatch(new AddArticleAccessory($targetId, (string) $accessory->quantity, $accessory->description, $accessory->replacementValue));
            } catch (ValidationException) {
            }
        }
        foreach ($source->preIssueChecks as $check) {
            try {
                $this->commands->dispatch(new AddArticlePreIssueCheck($targetId, $check->description));
            } catch (ValidationException) {
            }
        }
    }

    /** Eigene Seite zum Anlegen eines Bundles (articles/bundle-form.php). */
    public function createBundle(Request $request): void
    {
        $this->renderForm(null, [], ['is_bundle' => true]);
    }

    public function store(Request $request): void
    {
        $command = new CreateArticle(
            name: $request->input('name', '') ?? '',
            manufacturerId: $request->input('manufacturer_id', '') ?? '',
            prefix: $request->input('prefix', '') ?? '',
            categoryId: $this->nullIfEmpty($request->input('category_id')),
            description: $request->input('description'),
            weightValue: $this->nullIfEmpty($request->input('weight_value')),
            weightUnit: $this->nullIfEmpty($request->input('weight_unit')),
            dimensions: $request->input('dimensions'),
            purchasePrice: $this->nullIfEmpty($request->input('purchase_price')),
            inspectionTypeIds: $request->input('inspection_types_submitted') !== null ? $request->inputArray('inspection_type_ids') : null,
            inspectionIntervals: $request->inputMap('inspection_intervals'),
            protectionClass: $this->nullIfEmpty($request->input('protection_class')),
            isBillable: $request->input('is_billable') !== null,
            dailyRentalPrice: $this->nullIfEmpty($request->input('daily_rental_price')),
            is19Inch: $request->input('is_19_inch') !== null,
            rackWidth: $request->input('rack_width'),
            heightUnits: $this->nullIfEmpty($request->input('height_units')),
            installDepthCm: $this->nullIfEmpty($request->input('install_depth_cm')),
            hasFirmware: $request->input('has_firmware') !== null,
            isRentableIndividually: $request->input('not_rentable_individually') === null,
            isBundle: $request->input('is_bundle') !== null,
            bundleComponents: $this->bundleComponentsFromRequest($request),
            documentShortText: $request->input('document_short_text', '') ?? '',
            powerDistributor: $this->powerDistributorFromRequest($request) ?: null,
            cable: $this->cableFromRequest($request),
            digitalStagebox: $this->digitalStageboxFromRequest($request),
            mixingConsole: $this->mixingConsoleFromRequest($request),
        );

        try {
            $articleId = $this->commands->dispatch($command);
            $this->saveDryHirePrice((string) $articleId, $request);
            $this->saveFixedCurrentValue((string) $articleId, $request);
            $this->saveReplacementValue((string) $articleId, $request);
            $this->saveDeposit((string) $articleId, $request);
            $this->saveNetworkSettings((string) $articleId, $request);
            $this->saveInputPower((string) $articleId, $request);
            $duplicateOf = $this->nullIfEmpty($request->input('duplicate_of'));
            if ($duplicateOf !== null) {
                $this->copyArticleExtras($duplicateOf, (string) $articleId);
            }
            Flash::success(t('articles.flash.created'));
            Response::redirect('/artikel/' . $articleId);
        } catch (ValidationException $e) {
            $source = null;
            $duplicateOf = $this->nullIfEmpty($request->input('duplicate_of'));
            if ($duplicateOf !== null) {
                try {
                    $source = $this->queries->ask(new GetArticle($duplicateOf))->article;
                } catch (NotFoundException) {
                }
            }
            $this->renderForm($source, $e->errors(), $this->oldFromCommand($command) + $this->networkOld($request) + $this->inputPowerOld($request));
        }
    }

    /**
     * Amortisation box (migration 204): administrators only, not for bundles.
     *
     * @return array{profitability: ?\App\Application\Costing\Profitability\ArticleProfitability, profitabilityToday: ?\DateTimeImmutable, profitabilityPeriodLabel: string}
     */
    private function profitabilityBox(\App\Domain\Article\Article $article): array
    {
        $box = ['profitability' => null, 'profitabilityToday' => null, 'profitabilityPeriodLabel' => ''];
        if ($article->isBundle || CurrentUser::get()?->isAdministrator() !== true) {
            return $box;
        }
        try {
            $report = $this->queries->ask(new \App\Application\Costing\Query\GetArticleProfitability(articleId: $article->id));
        } catch (\Throwable $e) {
            error_log('Article profitability failed: ' . $e->getMessage());

            return $box;
        }

        return [
            'profitability' => $report->find($article->id),
            'profitabilityToday' => $report->today,
            'profitabilityPeriodLabel' => 'seit ' . $report->from->format('d.m.Y'),
        ];
    }

    public function show(Request $request): void
    {
        $id = $request->param('id');

        try {
            $detail = $this->queries->ask(new GetArticle($id));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        $editInventoryId = $this->nullIfEmpty($request->query('edit_inventory'));
        $editAccessoryId = $this->nullIfEmpty($request->query('edit_accessory'));
        $editPreIssueCheckId = $this->nullIfEmpty($request->query('edit_pre_issue_check'));
        $suppliers = $this->queries->ask(new ListSuppliers())->items;
        // Für die Beleg-Auswahl beim Anlegen/Bearbeiten einer Inventurnummer werden
        // bewusst alle Belege geladen (kein Filter nötig; die Liste ist für den
        // typischen Einsatzzweck überschaubar).
        $receipts = $this->queries->ask(new ListReceipts(page: 1, pageSize: 10000))->items;

        $rentalEntries = $this->queries->ask(new ListRentalsForArticle($id));
        $today = new \DateTimeImmutable('today');
        $upcomingRentals = array_values(array_filter($rentalEntries, fn ($entry) => $entry->rental->endDate >= $today));
        $pastRentals = array_values(array_filter($rentalEntries, fn ($entry) => $entry->rental->endDate < $today));
        // findByArticle liefert bereits neueste zuerst (Startdatum absteigend);
        // für "kommende Vermietungen" ist die nächstliegende zuerst sinnvoller.
        usort($upcomingRentals, fn ($a, $b) => $a->rental->startDate <=> $b->rental->startDate);

        // Verfügbarkeits-Ampel: eigener Monats-Navigationsparameter, getrennt
        // von "edit_inventory", damit beide unabhängig voneinander in der URL stehen können.
        $availabilityReference = MonthGridBuilder::parseMonth($request->query('verf_monat'));
        [$availabilityMonth, , $availabilityGridStart, $availabilityGridEnd] = MonthGridBuilder::bounds($availabilityReference);
        $availabilityWeeks = MonthGridBuilder::weeks($availabilityGridStart, $availabilityGridEnd);
        $availability = $this->queries->ask(new GetArticleAvailability(
            $id,
            $availabilityGridStart->format('Y-m-d'),
            $availabilityGridEnd->format('Y-m-d'),
        ));

        $rentalPricesByDay = null;
        if ($detail->article->isBillable && $detail->article->dailyRentalPrice !== null) {
            $priceTiers = $this->queries->ask(new GetPriceTiers());
            $pricingSettingsForDetail = $this->queries->ask(new GetPricingSettings());
            $rentalPricesByDay = RentalPriceCalculator::calculate(
                $detail->article->dailyRentalPrice,
                $priceTiers,
                $pricingSettingsForDetail->priceRoundingStep,
                $pricingSettingsForDetail->priceRoundingDirection,
            );
        }

        // Reiner Verkaufsbestand (siehe App\Domain\Stock\SaleStockLot) — ganz
        // bewusst NICHT dasselbe wie die Inventurnummern-Liste oben: diese
        // Exemplare haben nie eine eigene Inventurnummer und gelangen nie in
        // den Vermietpool (siehe App\Domain\Purchase\PurchaseTargetType).
        $saleStockQuantity = $this->stockLots->sumRemainingByArticle($id);
        $saleStockLots = $this->stockLots->findByArticle($id);
        $saleCustomers = $this->customers->findAll();

        // Paginate the inventory number list (page/pageSize like every other list).
        // An inventory number opened for editing always lands on its own page.
        $inventoryTotal = count($detail->inventoryNumbers);
        $inventoryPageSize = Pagination::pageSize($request, CurrentUser::get());
        $inventoryTotalPages = max(1, (int) ceil($inventoryTotal / $inventoryPageSize));
        $inventoryPage = min(Pagination::page($request), $inventoryTotalPages);
        if ($editInventoryId !== null) {
            foreach ($detail->inventoryNumbers as $index => $entry) {
                if ($entry->inventoryNumber->id === $editInventoryId) {
                    $inventoryPage = intdiv($index, $inventoryPageSize) + 1;
                    break;
                }
            }
        }
        $editInventoryEntry = null;
        foreach ($detail->inventoryNumbers as $entry) {
            if ($entry->inventoryNumber->id === $editInventoryId) {
                $editInventoryEntry = $entry;
                break;
            }
        }

        echo View::page('articles/show', [
            // Migration 202: home warehouse of the units (select in the add/edit forms).
            'warehouses' => $this->queries->ask(new \App\Application\Warehouse\Query\ListWarehouses())->items,
            'detail' => $detail,
            'articleInspectionTypeNames' => $this->inspectionTypeNames([$detail->article->id])[$detail->article->id] ?? [],
            'inventoryPageEntries' => array_slice($detail->inventoryNumbers, ($inventoryPage - 1) * $inventoryPageSize, $inventoryPageSize),
            'inventoryPage' => $inventoryPage,
            'inventoryPageSize' => $inventoryPageSize,
            'inventoryTotalPages' => $inventoryTotalPages,
            'inventoryListQuery' => array_diff_key(
                array_map(static fn ($value) => is_scalar($value) ? (string) $value : '', $request->query),
                ['page' => true, 'pageSize' => true, 'edit_inventory' => true],
            ),
            'editInventoryEntry' => $editInventoryEntry,
            'bundleComponentRows' => $detail->article->isBundle ? $this->bundleComponentRows($detail->article->id) : [],
            'containingBundles' => $this->containingBundles($detail->article->id),
            // Stromverteiler (Migration 117)
            'powerDistributor' => $detail->article->isBundle ? null : $this->queries->ask(new \App\Application\PowerDistributor\Query\GetPowerDistributor($detail->article->id)),
            // Leitungen (Migration 125)
            'cable' => $detail->article->isBundle ? null : $this->articleCable($detail->article->id),
            // Digitale Stagebox (Migration 152)
            'digitalStagebox' => $detail->article->isBundle ? null : $this->articleDigitalStagebox($detail->article->id),
            // Mixing console (migration 154); for stageboxes the consoles listing them as compatible
            'mixingConsole' => $detail->article->isBundle ? null : $this->articleMixingConsole($detail->article->id),
            'compatibleConsoles' => $detail->article->isBundle ? [] : $this->compatibleConsoles($detail->article->id),
            'editInventoryId' => $editInventoryId,
            // Networks (migration 155): interfaces, assigned addresses and the address forms
            'networkOverview' => $detail->article->isBundle ? null : $this->queries->ask(new \App\Application\Network\Query\GetArticleNetworkOverview($id)),
            'networkAddForm' => $detail->article->isBundle ? null : $this->queries->ask(new \App\Application\Network\Query\GetInventoryNumberNetworkForm($id)),
            'networkEditForm' => $detail->article->isBundle || $editInventoryId === null ? null : $this->queries->ask(new \App\Application\Network\Query\GetInventoryNumberNetworkForm($id, $editInventoryId)),
            // Power planning (migration 159)
            'articlePower' => $detail->article->isBundle ? null : $this->queries->ask(new \App\Application\PowerPlan\Query\GetArticleInputPower($id)),
            'editAccessoryId' => $editAccessoryId,
            'editPreIssueCheckId' => $editPreIssueCheckId,
            'suppliers' => $suppliers,
            'receipts' => $receipts,
            'upcomingRentals' => $upcomingRentals,
            'pastRentals' => $pastRentals,
            'availabilityWeeks' => $availabilityWeeks,
            'availabilityMonth' => $availabilityMonth,
            'availability' => $availability,
            'availabilityPrevMonth' => $availabilityMonth->modify('-1 month')->format('Y-m'),
            'availabilityNextMonth' => $availabilityMonth->modify('+1 month')->format('Y-m'),
            'rentalPricesByDay' => $rentalPricesByDay,
            'saleStockQuantity' => $saleStockQuantity,
            'saleStockLots' => $saleStockLots,
            'saleCustomers' => $saleCustomers,
            'saleStockErrors' => [],
            'errors' => [],
            'old' => [],
            ...$this->profitabilityBox($detail->article),
        ], activeNav: 'articles', title: t('articles.title') . ': ' . \App\Domain\Article\ArticleDisplayName::of($detail->article, $detail->manufacturer));
    }

    /** Verkauft eine Menge aus dem reinen Verkaufsbestand dieses Artikels (siehe SellArticleFromStockHandler) — legt dabei automatisch eine Rechnung (Entwurf) an. */
    public function sellFromStock(Request $request): void
    {
        $id = $request->param('id');
        $customerId = $request->input('customer_id', '') ?? '';
        $quantity = $request->input('quantity', '') ?? '';
        $salePrice = $request->input('sale_price', '') ?? '';
        $shippingAmount = $request->input('shipping_amount', '') ?? '';
        $note = $request->input('note', '') ?? '';

        try {
            $result = $this->commands->dispatch(new SellArticleFromStock(
                articleId: $id,
                quantity: $quantity,
                customerId: $customerId !== '' ? $customerId : null,
                salePrice: $salePrice,
                shippingAmount: $shippingAmount !== '' ? $shippingAmount : null,
                note: $note !== '' ? $note : null,
            ));

            Flash::success(t('articles.sell_stock.flash.success'));
            Response::redirect('/rechnungen/' . $result['invoiceId']);

            return;
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        }

        Response::redirect('/artikel/' . $id);
    }

    public function edit(Request $request): void
    {
        $id = $request->param('id');

        try {
            $detail = $this->queries->ask(new GetArticle($id));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        $this->renderForm($detail->article, [], [], $detail->article->id);
    }

    public function update(Request $request): void
    {
        $id = $request->param('id');

        $command = new UpdateArticle(
            id: $id,
            name: $request->input('name', '') ?? '',
            manufacturerId: $request->input('manufacturer_id', '') ?? '',
            prefix: $request->input('prefix', '') ?? '',
            categoryId: $this->nullIfEmpty($request->input('category_id')),
            description: $request->input('description'),
            weightValue: $this->nullIfEmpty($request->input('weight_value')),
            weightUnit: $this->nullIfEmpty($request->input('weight_unit')),
            dimensions: $request->input('dimensions'),
            purchasePrice: $this->nullIfEmpty($request->input('purchase_price')),
            inspectionTypeIds: $request->input('inspection_types_submitted') !== null ? $request->inputArray('inspection_type_ids') : null,
            inspectionIntervals: $request->inputMap('inspection_intervals'),
            protectionClass: $this->nullIfEmpty($request->input('protection_class')),
            isBillable: $request->input('is_billable') !== null,
            dailyRentalPrice: $this->nullIfEmpty($request->input('daily_rental_price')),
            is19Inch: $request->input('is_19_inch') !== null,
            rackWidth: $request->input('rack_width'),
            heightUnits: $this->nullIfEmpty($request->input('height_units')),
            installDepthCm: $this->nullIfEmpty($request->input('install_depth_cm')),
            hasFirmware: $request->input('has_firmware') !== null,
            isRentableIndividually: $request->input('not_rentable_individually') === null,
            isBundle: $request->input('is_bundle') !== null,
            bundleComponents: $this->bundleComponentsFromRequest($request),
            documentShortText: $request->input('document_short_text', '') ?? '',
            powerDistributor: $this->powerDistributorFromRequest($request),
            cable: $this->cableFromRequest($request),
            digitalStagebox: $this->digitalStageboxFromRequest($request),
            mixingConsole: $this->mixingConsoleFromRequest($request),
        );

        try {
            $this->commands->dispatch($command);
            $this->saveDryHirePrice($id, $request);
            $this->saveFixedCurrentValue($id, $request);
            $this->saveReplacementValue($id, $request);
            $this->saveDeposit($id, $request);
            $this->saveNetworkSettings($id, $request);
            $this->saveInputPower($id, $request);
            Flash::success(t('articles.flash.updated'));
            Response::redirect('/artikel/' . $id);
        } catch (ValidationException $e) {
            $detail = $this->queries->ask(new GetArticle($id));
            $this->renderForm($detail->article, $e->errors(), $this->oldFromCommand($command) + $this->networkOld($request) + $this->inputPowerOld($request), $id);
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());
        }
    }

    /** Dry-Hire-Tagesmietsatz (Migration 142) – nur wenn das Feld im Formular war. */
    private function saveDryHirePrice(string $articleId, Request $request): void
    {
        if ($request->input('dry_hire_section') !== '1') {
            return;
        }
        try {
            $this->commands->dispatch(new \App\Application\DryHire\Command\SetArticleDryHirePrice($articleId, $request->input('dry_hire_daily_price')));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        }
    }

    /** Network interface of the article (migration 155) – only if the section was part of the form. */
    private function saveNetworkSettings(string $articleId, Request $request): void
    {
        if ($request->input('network_section') !== '1') {
            return;
        }
        try {
            $this->commands->dispatch(new \App\Application\Network\Command\SaveArticleNetworkSettings(
                $articleId,
                $request->input('has_network_interface') !== null,
                $request->input('requires_dhcp') !== null,
            ));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        }
    }

    /** Input power of the device (migration 159) – only if the field was part of the form. */
    private function saveInputPower(string $articleId, Request $request): void
    {
        if ($request->input('input_power_section') !== '1') {
            return;
        }
        try {
            $this->commands->dispatch(new \App\Application\PowerPlan\Command\SetArticleInputPower($articleId, $request->input('input_power_w'), $request->input('avg_power_w')));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        }
    }

    /** @return array<string, string> input power for re-rendering the form after validation errors */
    private function inputPowerOld(Request $request): array
    {
        return $request->input('input_power_section') === '1' ? ['input_power_w' => (string) $request->input('input_power_w', ''), 'avg_power_w' => (string) $request->input('avg_power_w', '')] : [];
    }

    /** @return array<string, bool> network checkboxes for re-rendering the form after validation errors */
    private function networkOld(Request $request): array
    {
        if ($request->input('network_section') !== '1') {
            return [];
        }

        return [
            'has_network_interface' => $request->input('has_network_interface') !== null,
            'requires_dhcp' => $request->input('requires_dhcp') !== null,
        ];
    }

    /** Fester Zeitwert für die Versicherungsliste (Migration 144) – nur wenn das Feld im Formular war. */
    private function saveFixedCurrentValue(string $articleId, Request $request): void
    {
        if ($request->input('fixed_current_value_section') !== '1') {
            return;
        }
        try {
            $this->commands->dispatch(new \App\Application\Insurance\Command\SetArticleFixedCurrentValue($articleId, $request->input('fixed_current_value')));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        }
    }

    /** Replacement value per unit (migration 192) – only if the field was part of the form. */
    private function saveReplacementValue(string $articleId, Request $request): void
    {
        if ($request->input('replacement_value_section') !== '1') {
            return;
        }
        try {
            $this->commands->dispatch(new \App\Application\Damage\Command\SetArticleReplacementValue($articleId, $request->input('replacement_value')));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        }
    }

    /** Deposit per piece (migration 194) – only if the field was part of the form. */
    private function saveDeposit(string $articleId, Request $request): void
    {
        if ($request->input('deposit_section') !== '1') {
            return;
        }
        try {
            $this->commands->dispatch(new \App\Application\Deposit\Command\SetArticleDeposit($articleId, $request->input('deposit_amount')));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        }
    }

    public function destroy(Request $request): void
    {
        $id = $request->param('id');

        try {
            $this->commands->dispatch(new DeleteArticle($id));
            Flash::success(t('articles.flash.deleted'));
            Response::redirect('/artikel');
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());
        }
    }

    public function activate(Request $request): void
    {
        $this->setActive($request, true);
    }

    public function deactivate(Request $request): void
    {
        $this->setActive($request, false);
    }

    private function setActive(Request $request, bool $isActive): void
    {
        $id = $request->param('id');

        try {
            $this->commands->dispatch(new SetArticleActive($id, $isActive));
            Flash::success($isActive ? t('articles.flash.activated') : t('articles.flash.deactivated'));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/artikel/' . $id);
    }

    /**
     * Upload one or more article images (multi-select or drag and drop).
     *
     * Accepts "images[]" (multiple) as well as the legacy single field "image".
     * The drag-and-drop zone on the article page sends one file per fetch()
     * request (X-Requested-With) so large batches stay within
     * post_max_size/max_file_uploads; those requests get a JSON response
     * instead of a redirect with flash messages.
     */
    public function uploadImage(Request $request): void
    {
        $articleId = $request->param('id');
        $ajax = $request->ajax;

        $files = $request->fileList('images');
        if ($files === [] && ($single = $request->file('images') ?? $request->file('image')) !== null) {
            $files = [$single];
        }

        if ($files === []) {
            if ($ajax) {
                Response::json(['added' => 0, 'errors' => [t('articles.show.images_flash_none_selected')]], 422);

                return;
            }
            Flash::error(t('articles.show.images_flash_none_selected'));
            Response::redirect('/artikel/' . $articleId);

            return;
        }

        $added = 0;
        $errors = [];
        foreach ($files as $file) {
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $errors[] = $file['name'] . ': ' . t('articles.show.images_upload_failed');
                continue;
            }
            try {
                $this->commands->dispatch(new AddArticleImage($articleId, $file));
                $added++;
            } catch (ValidationException $e) {
                $errors[] = $file['name'] . ': ' . implode(' ', $e->errors());
            } catch (NotFoundException $e) {
                if ($ajax) {
                    Response::json(['added' => $added, 'errors' => [$e->getMessage()]], 404);

                    return;
                }
                Response::notFound($e->getMessage());

                return;
            }
        }

        if ($ajax) {
            Response::json(['added' => $added, 'errors' => $errors], $added === 0 ? 422 : 200);

            return;
        }

        if ($added > 0) {
            Flash::success($added === 1
                ? t('articles.show.images_flash_added_one')
                : t('articles.show.images_flash_added_many', ['count' => (string) $added]));
        }
        if ($errors !== []) {
            Flash::error(implode(' ', $errors));
        }

        Response::redirect('/artikel/' . $articleId);
    }

    public function deleteImage(Request $request): void
    {
        $imageId = $request->param('imageId');
        $articleId = $request->input('article_id', '') ?? '';

        try {
            $this->commands->dispatch(new DeleteArticleImage($imageId));
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }

        Response::redirect('/artikel/' . $articleId);
    }

    /** Dokumentbild wählen bzw. (leere image_id) entfernen, siehe SetArticleDocumentImage. */
    public function setDocumentImage(Request $request): void
    {
        $articleId = $request->param('id');
        $imageId = $request->input('image_id');

        try {
            $this->commands->dispatch(new SetArticleDocumentImage($articleId, $imageId !== null && $imageId !== '' ? $imageId : null));
            Flash::success(t($imageId !== null && $imageId !== '' ? 'articles.show.document_image_flash_selected' : 'articles.show.document_image_flash_removed'));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/artikel/' . $articleId);
    }

    public function enableChannel(Request $request): void
    {
        $this->setChannelEnabled($request, true);
    }

    public function disableChannel(Request $request): void
    {
        $this->setChannelEnabled($request, false);
    }

    private function setChannelEnabled(Request $request, bool $enabled): void
    {
        $articleId = $request->param('id');
        $channel = SalesChannel::tryFrom($request->param('channel'));

        if ($channel === null) {
            Response::notFound(t('articles.show.channels.unknown_channel'));

            return;
        }

        try {
            /** @var \App\Domain\Article\ArticleChannelListing $listing */
            $listing = $this->commands->dispatch(new SetArticleChannelEnabled($articleId, $channel, $enabled));
            if ($enabled && $listing->status === ChannelSyncStatus::Failed) {
                Flash::error(t('articles.show.channels.flash.sync_failed', ['channel' => $channel->label(), 'error' => (string) $listing->lastError]));
            } elseif ($enabled) {
                Flash::success(t('articles.show.channels.flash.enabled', ['channel' => $channel->label()]));
            } else {
                Flash::success(t('articles.show.channels.flash.disabled', ['channel' => $channel->label()]));
            }
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/artikel/' . $articleId);
    }

    public function syncChannel(Request $request): void
    {
        $articleId = $request->param('id');
        $channel = SalesChannel::tryFrom($request->param('channel'));

        if ($channel === null) {
            Response::notFound(t('articles.show.channels.unknown_channel'));

            return;
        }

        try {
            /** @var \App\Domain\Article\ArticleChannelListing $listing */
            $listing = $this->commands->dispatch(new SyncArticleChannel($articleId, $channel));
            if ($listing->status === ChannelSyncStatus::Failed) {
                Flash::error(t('articles.show.channels.flash.sync_failed', ['channel' => $channel->label(), 'error' => (string) $listing->lastError]));
            } else {
                Flash::success(t('articles.show.channels.flash.enabled', ['channel' => $channel->label()]));
            }
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/artikel/' . $articleId);
    }

    public function addInventoryNumber(Request $request): void
    {
        $articleId = $request->param('id');
        $acquisitionDate = $this->nullIfEmpty($request->input('acquisition_date'));
        $supplierId = $this->nullIfEmpty($request->input('supplier_id'));
        $receiptId = $this->nullIfEmpty($request->input('receipt_id'));
        $purchasePriceOverride = $this->nullIfEmpty($request->input('purchase_price'));
        $storageLocation = $this->nullIfEmpty($request->input('storage_location'));
        $installedFirmwareVersionId = $this->nullIfEmpty($request->input('installed_firmware_version_id'));

        // Batch creation from the modal: the same details are applied to every
        // new number. Network addresses are unique per device, so they are only
        // accepted when exactly one number is created.
        $rawQuantity = trim((string) ($request->input('quantity') ?? '1'));
        if ($rawQuantity === '') {
            $rawQuantity = '1';
        }
        if (preg_match('/^\d+$/', $rawQuantity) !== 1 || (int) $rawQuantity < 1 || (int) $rawQuantity > self::MAX_INVENTORY_BATCH) {
            Flash::error(t('articles.show.inventory_batch_invalid_quantity', ['max' => (string) self::MAX_INVENTORY_BATCH]));
            Response::redirect('/artikel/' . $articleId);

            return;
        }
        $quantity = (int) $rawQuantity;
        $networkInterfaces = $quantity === 1 ? $this->networkInterfacesFromRequest($request) : null;

        $created = 0;
        try {
            for ($i = 0; $i < $quantity; $i++) {
                $this->commands->dispatch(new AddInventoryNumber($articleId, $acquisitionDate, $supplierId, $receiptId, $purchasePriceOverride, $storageLocation, $installedFirmwareVersionId, $networkInterfaces, $this->nullIfEmpty($request->input('warehouse_id'))));
                $created++;
            }
            Flash::success($created === 1
                ? 'Inventurnummer wurde angelegt.'
                : t('articles.show.inventory_batch_created', ['count' => (string) $created]));
        } catch (ValidationException $e) {
            // Validation runs before anything is saved, so a failure normally
            // happens on the first number; report partial success otherwise.
            $prefix = $created > 0 ? t('articles.show.inventory_batch_partial', ['count' => (string) $created]) . ' ' : '';
            Flash::error($prefix . implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/artikel/' . $articleId);
    }

    public function updateInventoryNumber(Request $request): void
    {
        $inventoryNumberId = $request->param('id');
        $articleId = $request->input('article_id', '') ?? '';
        $acquisitionDate = $this->nullIfEmpty($request->input('acquisition_date'));
        $supplierId = $this->nullIfEmpty($request->input('supplier_id'));
        $receiptId = $this->nullIfEmpty($request->input('receipt_id'));
        $purchasePriceOverride = $this->nullIfEmpty($request->input('purchase_price'));
        $storageLocation = $this->nullIfEmpty($request->input('storage_location'));
        $installedFirmwareVersionId = $this->nullIfEmpty($request->input('installed_firmware_version_id'));

        try {
            $this->commands->dispatch(new UpdateInventoryNumber(
                $inventoryNumberId,
                $acquisitionDate,
                $supplierId,
                $receiptId,
                $purchasePriceOverride,
                $storageLocation,
                $installedFirmwareVersionId,
                currentValue: $request->input('current_value'),
                updateCurrentValue: $request->input('current_value_section') === '1',
                networkInterfaces: $this->networkInterfacesFromRequest($request),
                warehouseId: $this->nullIfEmpty($request->input('warehouse_id')),
                updateWarehouse: $request->input('warehouse_section') === '1',
            ));
            Flash::success('Inventurnummer wurde aktualisiert.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
            Response::redirect($this->inventoryListUrl($articleId, $request, ['edit_inventory' => $inventoryNumberId]));

            return;
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect($this->inventoryListUrl($articleId, $request));
    }

    /**
     * Article page URL that returns to the inventory number list on the page
     * the form was submitted from (hidden fields "page"/"pageSize").
     *
     * @param array<string, string> $extra
     */
    private function inventoryListUrl(string $articleId, Request $request, array $extra = []): string
    {
        $params = [];
        foreach (['page', 'pageSize'] as $key) {
            $value = $request->input($key, '') ?? '';
            if (preg_match('/^[1-9]\d{0,5}$/', $value) === 1) {
                $params[$key] = $value;
            }
        }
        $query = http_build_query($params + $extra);

        return '/artikel/' . $articleId . ($query !== '' ? '?' . $query : '') . '#inventurnummern';
    }

    /**
     * Network rows of the inventory number form (migration 155):
     * network[<interface key>][network_id|ipv4|ipv6|mac]; null if the form has no network section.
     *
     * @return array<string, array<string, string>>|null
     */
    private function networkInterfacesFromRequest(Request $request): ?array
    {
        if ($request->input('network_section') !== '1') {
            return null;
        }
        $rows = [];
        foreach (is_array($request->post['network'] ?? null) ? $request->post['network'] : [] as $key => $row) {
            if (is_string($key) && is_array($row)) {
                $rows[$key] = array_map(static fn ($value) => is_string($value) ? $value : '', $row);
            }
        }

        return $rows;
    }

    public function deleteInventoryNumber(Request $request): void
    {
        $inventoryNumberId = $request->param('id');
        $articleId = $request->input('article_id', '') ?? '';

        try {
            $this->commands->dispatch(new DeleteInventoryNumber($inventoryNumberId));
            Flash::success('Inventurnummer wurde gelöscht.');
        } catch (ConflictException|NotFoundException $e) {
            Flash::error($e->getMessage());
        }

        Response::redirect($this->inventoryListUrl($articleId, $request));
    }

    public function addFirmwareVersion(Request $request): void
    {
        $articleId = $request->param('id');
        $version = $request->input('version', '') ?? '';
        $releasedAt = $this->nullIfEmpty($request->input('released_at'));

        try {
            $this->commands->dispatch(new AddFirmwareVersion($articleId, $version, $releasedAt));
            Flash::success('Firmware-Version wurde angelegt.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/artikel/' . $articleId);
    }

    public function deleteFirmwareVersion(Request $request): void
    {
        $firmwareVersionId = $request->param('id');
        $articleId = $request->input('article_id', '') ?? '';

        try {
            $this->commands->dispatch(new DeleteFirmwareVersion($firmwareVersionId));
            Flash::success('Firmware-Version wurde gelöscht.');
        } catch (ConflictException|NotFoundException $e) {
            Flash::error($e->getMessage());
        }

        Response::redirect('/artikel/' . $articleId);
    }

    public function addAccessory(Request $request): void
    {
        $articleId = $request->param('id');
        $quantity = $request->input('quantity', '') ?? '';
        $description = $request->input('description', '') ?? '';

        try {
            $this->commands->dispatch(new AddArticleAccessory($articleId, $quantity, $description, $request->input('replacement_value')));
            Flash::success('Zubehör wurde hinzugefügt.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/artikel/' . $articleId);
    }

    public function updateAccessory(Request $request): void
    {
        $accessoryId = $request->param('id');
        $articleId = $request->input('article_id', '') ?? '';
        $quantity = $request->input('quantity', '') ?? '';
        $description = $request->input('description', '') ?? '';

        try {
            $this->commands->dispatch(new UpdateArticleAccessory($accessoryId, $quantity, $description, $request->input('replacement_value')));
            Flash::success('Zubehör wurde aktualisiert.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
            Response::redirect('/artikel/' . $articleId . '?edit_accessory=' . $accessoryId);

            return;
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/artikel/' . $articleId);
    }

    public function deleteAccessory(Request $request): void
    {
        $accessoryId = $request->param('id');
        $articleId = $request->input('article_id', '') ?? '';

        try {
            $this->commands->dispatch(new DeleteArticleAccessory($accessoryId));
            Flash::success('Zubehör wurde gelöscht.');
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }

        Response::redirect('/artikel/' . $articleId);
    }

    public function addPreIssueCheck(Request $request): void
    {
        $articleId = $request->param('id');
        $description = $request->input('description', '') ?? '';

        try {
            $this->commands->dispatch(new AddArticlePreIssueCheck($articleId, $description));
            Flash::success('Vor-Ausgabe-Check wurde hinzugefügt.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/artikel/' . $articleId);
    }

    public function updatePreIssueCheck(Request $request): void
    {
        $checkId = $request->param('id');
        $articleId = $request->input('article_id', '') ?? '';
        $description = $request->input('description', '') ?? '';

        try {
            $this->commands->dispatch(new UpdateArticlePreIssueCheck($checkId, $description));
            Flash::success('Vor-Ausgabe-Check wurde aktualisiert.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
            Response::redirect('/artikel/' . $articleId . '?edit_pre_issue_check=' . $checkId);

            return;
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/artikel/' . $articleId);
    }

    public function deletePreIssueCheck(Request $request): void
    {
        $checkId = $request->param('id');
        $articleId = $request->input('article_id', '') ?? '';

        try {
            $this->commands->dispatch(new DeleteArticlePreIssueCheck($checkId));
            Flash::success('Vor-Ausgabe-Check wurde gelöscht.');
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }

        Response::redirect('/artikel/' . $articleId);
    }

    public function generateAdImage(Request $request): void
    {
        $articleId = $request->param('id');
        $format = $request->input('format', '') ?? '';
        $sourceArticleImageId = $request->input('source_article_image_id');
        $additionalInstructions = $request->input('additional_instructions');
        $count = (int) ($request->input('count', '1') ?? '1');
        $includeArticleName = $request->input('include_article_name') === '1';
        $includeProperties = $request->input('include_properties') === '1';
        $includePrice = $request->input('include_price') === '1';
        $priceAsFrom = $request->input('price_as_from') === '1';
        $useGalleryImages = $request->input('use_gallery_images') === '1';
        // The photo selection only applies while gallery images are used.
        if (!$useGalleryImages) {
            $sourceArticleImageId = null;
        }

        try {
            $ids = $this->commands->dispatch(new GenerateArticleAdImage(
                $articleId,
                $format,
                $sourceArticleImageId,
                $additionalInstructions,
                $count,
                $includeArticleName,
                $includeProperties,
                $includePrice,
                $useGalleryImages,
                $priceAsFrom,
            ));
            $generated = is_array($ids) ? count($ids) : 1;
            Flash::success($generated === 1
                ? t('articles.show.ad_images_flash_generated')
                : t('articles.show.ad_images_flash_generated_many', ['count' => (string) $generated]));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/artikel/' . $articleId);
    }

    public function refineAdImage(Request $request): void
    {
        $imageId = $request->param('id');
        $articleId = $request->input('article_id', '') ?? '';
        $instructions = $request->input('instructions', '') ?? '';
        $count = (int) ($request->input('count', '1') ?? '1');

        try {
            $ids = $this->commands->dispatch(new RefineArticleAdImage($imageId, $instructions, $count));
            $generated = is_array($ids) ? count($ids) : 1;
            Flash::success($generated === 1
                ? t('articles.show.ad_images_flash_refined')
                : t('articles.show.ad_images_flash_refined_many', ['count' => (string) $generated]));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }

        Response::redirect('/artikel/' . $articleId);
    }

    public function addAdImageToGallery(Request $request): void
    {
        $imageId = $request->param('id');
        $articleId = $request->input('article_id', '') ?? '';

        try {
            $this->commands->dispatch(new AddArticleAdImageToGallery($imageId));
            Flash::success(t('articles.show.ad_images_flash_added_to_gallery'));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }

        Response::redirect('/artikel/' . $articleId);
    }

    public function deleteAdImage(Request $request): void
    {
        $imageId = $request->param('id');
        $articleId = $request->input('article_id', '') ?? '';

        try {
            $this->commands->dispatch(new DeleteArticleAdImage($imageId));
            Flash::success(t('articles.show.ad_images_flash_deleted'));
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }

        Response::redirect('/artikel/' . $articleId);
    }

    /**
     * Liefert ein generiertes Werbebild aus, analog zu showImage() (siehe
     * dort) — authentifiziert über den Controller statt über public/, mit
     * erneuter Prüfung, dass die Datei tatsächlich zu diesem Artikel gehört.
     */
    public function showAdImage(Request $request): void
    {
        $articleId = $request->param('id');
        $filename = $request->param('filename');
        $imagePath = $articleId . '/' . $filename;

        try {
            $detail = $this->queries->ask(new GetArticle($articleId));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        $match = null;
        foreach ($detail->adImages as $adImage) {
            if ($adImage->filePath === $imagePath) {
                $match = $adImage;
            }
        }

        if ($match === null) {
            Response::notFound('Werbebild wurde nicht gefunden.');

            return;
        }

        $absolutePath = $this->fileStorage->absolutePath('article-ad-images', $match->filePath);
        $mimeType = function_exists('mime_content_type') ? (mime_content_type($absolutePath) ?: 'image/png') : 'image/png';

        Response::file($absolutePath, basename($match->filePath), $mimeType);
    }

    /**
     * Lädt direkt von der Artikelseite aus ein neues Hinweisdokument (z. B.
     * Bedienungsanleitung) hoch und ordnet es sofort diesem Artikel zu —
     * nutzt denselben Command wie die zentrale Hinweisdokumente-Verwaltung
     * (siehe NoticeDocumentController), nur mit articleIds = [diesem Artikel].
     */
    public function uploadNoticeDocument(Request $request): void
    {
        $articleId = $request->param('id');
        $file = $request->file('document');

        try {
            $this->commands->dispatch(new UploadNoticeDocument(
                name: $request->input('name', '') ?? '',
                uploadedFile: $file ?? ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0],
                articleIds: [$articleId],
            ));
            Flash::success(t('articles.show.notice_documents_flash_uploaded'));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        }

        Response::redirect('/artikel/' . $articleId);
    }

    public function removeNoticeDocument(Request $request): void
    {
        $articleId = $request->param('id');
        $documentId = $request->param('documentId');

        try {
            $this->commands->dispatch(new RemoveNoticeDocumentFromArticle($documentId, $articleId));
            Flash::success(t('articles.show.notice_documents_flash_removed'));
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }

        Response::redirect('/artikel/' . $articleId);
    }

    /** @param array<string, string> $errors @param array<string, mixed> $old */
    private function renderForm(?\App\Domain\Article\Article $article, array $errors, array $old, ?string $editingId = null): void
    {
        $manufacturers = $this->queries->ask(new ListManufacturers());
        $categories = $this->queries->ask(new ListCategories());

        // Bundle-Bestandteile: bei Validierungsfehler die eingegebenen Zeilen
        // (Labels nachgeschlagen), sonst die gespeicherten.
        $bundleComponentRows = [];
        if (array_key_exists('bundle_components', $old)) {
            foreach ($old['bundle_components'] as $row) {
                if (trim($row['article_id']) === '') {
                    continue;
                }
                $bundleComponentRows[] = [
                    'article_id' => $row['article_id'],
                    'label' => $this->articleLabel($row['article_id']) ?? '',
                    'quantity' => (int) $row['quantity'],
                    'alternatives' => $this->alternativeRows(array_filter(array_map('trim', explode(',', (string) ($row['alternative_ids'] ?? ''))))),
                ];
            }
        } elseif ($article !== null && $article->isBundle) {
            $bundleComponentRows = $this->bundleComponentRows($article->id);
        }

        // Bundles haben ein eigenes, schlankes Formular (Nutzerwunsch).
        $bundleMode = ($article?->isBundle ?? false) || !empty($old['is_bundle']);

        // Leitungen haben ebenfalls ein eigenes Formular (Nutzerwunsch): bei
        // Artikeln der Kategorie "Leitungen" bzw. beim Anlegen über ?leitung=1.
        $cableCategoryId = $this->queries->ask(new \App\Application\Category\Query\GetCableCategoryId());
        $cableMode = !$bundleMode && $cableCategoryId !== null
            && (array_key_exists('category_id', $old) ? $old['category_id'] === $cableCategoryId : $article?->categoryId === $cableCategoryId);
        $cableSettingsForForm = $cableMode ? $this->cableSettings() : null;
        if ($cableMode && $cableSettingsForForm !== null) {
            $generic = null;
            foreach ($manufacturers as $manufacturer) {
                if ($manufacturer->isGeneric) {
                    $generic = $manufacturer;
                    break;
                }
            }
            echo View::page('articles/cable-form', [
                'article' => $article,
                'errors' => $errors,
                'old' => $old,
                'editingId' => $editingId,
                'cable' => $article !== null ? $this->articleCable($article->id) : null,
                'cableCategoryId' => $cableCategoryId,
                'cableSettings' => $cableSettingsForForm,
                'genericManufacturer' => $generic,
            ], activeNav: 'articles', title: $article !== null ? 'Leitung bearbeiten' : 'Neue Leitung');

            return;
        }

        echo View::page($bundleMode ? 'articles/bundle-form' : 'articles/form', [
            'article' => $article,
            'bundleComponentRows' => $bundleComponentRows,
            'manufacturers' => $manufacturers,
            'categories' => $categories,
            'errors' => $errors,
            'old' => $old,
            'editingId' => $editingId,
            // Stromverteiler (Migration 117): Angaben direkt im Artikelformular.
            'powerDistributor' => $article !== null && !$article->isBundle ? $this->queries->ask(new \App\Application\PowerDistributor\Query\GetPowerDistributor($article->id)) : null,
            'powerDistributorCategoryId' => $this->queries->ask(new \App\Application\Category\Query\GetPowerDistributorCategoryId()),
            // Inspections (migration 190)
            'inspectionTypes' => $this->inspectionTypes?->findAll() ?? [],
            'articleInspectionAssignments' => $article !== null ? ($this->inspectionAssignments?->forArticle($article->id) ?? []) : [],
            // Leitungen (Migration 125): Typ, Länge, Steckverbinder direkt im Artikelformular.
            'cable' => $article !== null && !$article->isBundle ? $this->articleCable($article->id) : null,
            'cableCategoryId' => $this->queries->ask(new \App\Application\Category\Query\GetCableCategoryId()),
            'cableSettings' => $this->cableSettings(),
            // Digitale Stagebox (Migration 152): Protokoll, Ein- und Ausgänge direkt im Artikelformular.
            'digitalStagebox' => $article !== null && !$article->isBundle ? $this->articleDigitalStagebox($article->id) : null,
            'digitalStageboxCategoryId' => $this->queries->ask(new \App\Application\Category\Query\GetDigitalStageboxCategoryId()),
            'digitalStageboxSettings' => $this->digitalStageboxSettings(),
            // Mixing console (migration 154): analog or digital console details directly in the article form.
            'mixingConsole' => $article !== null && !$article->isBundle ? $this->articleMixingConsole($article->id) : null,
            'mixingConsoleCategoryId' => $this->queries->ask(new \App\Application\Category\Query\GetMixingConsoleCategoryId()),
            'mixingConsoleFormData' => $this->mixingConsoleFormData(),
            // Networks (migration 155): network interface of the article
            'networkOverview' => $article !== null && !$article->isBundle ? $this->queries->ask(new \App\Application\Network\Query\GetArticleNetworkOverview($article->id)) : null,
            // Power planning (migrations 159, 173): peak and average power of the device
            'articlePower' => $article !== null && !$article->isBundle ? $this->queries->ask(new \App\Application\PowerPlan\Query\GetArticleInputPower($article->id)) : null,
        ], activeNav: 'articles', title: $bundleMode ? ($article !== null ? t('articles.bundle.edit') : t('articles.bundle.new')) : ($article !== null ? t('articles.edit') : t('articles.new')));
    }

    /** @return array<string, mixed> */
    private function oldFromCommand(CreateArticle|UpdateArticle $command): array
    {
        return [
            'name' => $command->name,
            'manufacturer_id' => $command->manufacturerId,
            'prefix' => $command->prefix,
            'category_id' => $command->categoryId,
            'description' => $command->description,
            'weight_value' => $command->weightValue,
            'weight_unit' => $command->weightUnit,
            'dimensions' => $command->dimensions,
            'purchase_price' => $command->purchasePrice,
            'inspection_type_ids' => $command->inspectionTypeIds,
            'inspection_intervals' => $command->inspectionIntervals,
            'protection_class' => $command->protectionClass,
            'is_billable' => $command->isBillable,
            'daily_rental_price' => $command->dailyRentalPrice,
            'is_19_inch' => $command->is19Inch,
            'rack_width' => $command->rackWidth,
            'height_units' => $command->heightUnits,
            'install_depth_cm' => $command->installDepthCm,
            'has_firmware' => $command->hasFirmware,
            'not_rentable_individually' => !$command->isRentableIndividually,
            'is_bundle' => $command->isBundle,
            'bundle_components' => $command->bundleComponents,
            'document_short_text' => $command->documentShortText,
            // Stromverteiler (Migration 117)
            'power_distributor' => $command->powerDistributor instanceof \App\Application\PowerDistributor\PowerDistributorInput ? [
                'inlet_type' => (string) $command->powerDistributor->inletType,
                'notes' => (string) $command->powerDistributor->notes,
                'devices' => $command->powerDistributor->devices,
                'outlets' => $command->powerDistributor->outlets,
            ] : null,
            // Leitungen (Migration 125)
            'cable_type_id' => $command->cable?->cableTypeId,
            'cable_length' => $command->cable?->length,
            'cable_connector_a' => $command->cable?->connectorAId,
            'cable_connector_b' => $command->cable?->connectorBId,
            // Analog multicore (migration 157)
            'multicore_sends' => $command->cable?->multicoreSends,
            'multicore_returns' => $command->cable?->multicoreReturns,
            'multicore_on_drum' => $command->cable?->multicoreOnDrum,
            'multicore_has_harting' => $command->cable?->multicoreHasHarting,
            // Digitale Stagebox (Migration 152)
            'stagebox_protocol_id' => $command->digitalStagebox?->protocolId,
            'stagebox_inputs_xlr' => $command->digitalStagebox?->inputsXlr,
            'stagebox_inputs_combo' => $command->digitalStagebox?->inputsCombo,
            'stagebox_outputs_analog' => $command->digitalStagebox?->outputsAnalog,
            'stagebox_outputs_aes' => $command->digitalStagebox?->outputsAes,
            // Mixing console (migration 154)
            'mixing_console' => $command->mixingConsole,
        ];
    }

    /**
     * Stromverteiler-Angaben aus dem Artikelformular (Migration 117): Eingabe
     * oder null (Formular ohne diesen Abschnitt, z. B. Bundle-Formular). Ob
     * sie gespeichert werden, entscheidet die Kategorie (Migration 118).
     */
    private function powerDistributorFromRequest(Request $request): \App\Application\PowerDistributor\PowerDistributorInput|false|null
    {
        if ($request->input('power_distributor_section') === null) {
            return null;
        }
        $rows = static function (mixed $raw): array {
            $result = [];
            foreach (is_array($raw) ? $raw : [] as $row) {
                if (is_array($row)) {
                    $result[] = array_map(static fn ($value) => is_string($value) ? $value : '', $row);
                }
            }

            return $result;
        };

        return new \App\Application\PowerDistributor\PowerDistributorInput(
            $request->input('pd_inlet_type'),
            $request->input('pd_notes'),
            $rows($request->post['pd_devices'] ?? []),
            $rows($request->post['pd_outlets'] ?? []),
        );
    }

    /** Leitungsangaben aus dem Artikelformular (Migration 125), null ohne diesen Abschnitt. */
    private function cableFromRequest(Request $request): ?\App\Application\Cable\CableInput
    {
        if ($request->input('cable_section') === null) {
            return null;
        }

        return new \App\Application\Cable\CableInput(
            $request->input('cable_type_id'),
            $request->input('cable_length'),
            $request->input('cable_connector_a'),
            $request->input('cable_connector_b'),
            // Analog multicore (migration 157)
            $request->input('multicore_sends'),
            $request->input('multicore_returns'),
            $request->input('multicore_on_drum') !== null,
            $request->input('multicore_has_harting') !== null,
        );
    }

    /** Angaben der digitalen Stagebox aus dem Artikelformular (Migration 152), null ohne diesen Abschnitt. */
    private function digitalStageboxFromRequest(Request $request): ?\App\Application\DigitalStagebox\DigitalStageboxInput
    {
        if ($request->input('digital_stagebox_section') === null) {
            return null;
        }

        return new \App\Application\DigitalStagebox\DigitalStageboxInput(
            $request->input('stagebox_protocol_id'),
            $request->input('stagebox_inputs_xlr'),
            $request->input('stagebox_inputs_combo'),
            $request->input('stagebox_outputs_analog'),
            $request->input('stagebox_outputs_aes'),
        );
    }

    /** Mixing console fields from the article form (migration 154), null without this section. */
    private function mixingConsoleFromRequest(Request $request): ?\App\Application\MixingConsole\MixingConsoleInput
    {
        if ($request->input('mixing_console_section') === null) {
            return null;
        }
        $rows = static function (mixed $raw): array {
            $result = [];
            foreach (is_array($raw) ? $raw : [] as $row) {
                if (is_array($row)) {
                    $result[] = array_map(static fn ($value) => is_string($value) ? $value : '', $row);
                }
            }

            return $result;
        };
        $stageboxes = [];
        foreach (is_array($request->post['mc_stageboxes'] ?? null) ? $request->post['mc_stageboxes'] : [] as $id => $value) {
            if (is_string($value)) {
                $stageboxes[(string) $id] = $value;
            }
        }

        return new \App\Application\MixingConsole\MixingConsoleInput(
            $request->input('mc_type'),
            micInputs: $request->input('mc_mic_inputs'),
            stereoInputs: $request->input('mc_stereo_inputs'),
            comboInputs: $request->input('mc_combo_inputs'),
            auxPre: $request->input('mc_aux_pre'),
            auxPost: $request->input('mc_aux_post'),
            auxSwitchable: $request->input('mc_aux_switchable'),
            subgroups: $request->input('mc_subgroups'),
            hasMonoMaster: $request->input('mc_mono_master') === '1',
            localInputs: $request->input('mc_local_inputs'),
            localOutputs: $request->input('mc_local_outputs'),
            expansionSlots: $request->input('mc_expansion_slots'),
            expansionSlotType: $request->input('mc_expansion_slot_type'),
            interfaces: $rows($request->post['mc_interfaces'] ?? []),
            channels: $rows($request->post['mc_channels'] ?? []),
            cards: $rows($request->post['mc_cards'] ?? []),
            stageboxes: $stageboxes,
        );
    }

    private function articleMixingConsole(string $articleId): ?\App\Application\MixingConsole\Query\ArticleMixingConsoleDetail
    {
        try {
            return $this->queries->ask(new \App\Application\MixingConsole\Query\GetArticleMixingConsole($articleId));
        } catch (\PDOException) {
            return null; // migration 154 not applied yet
        }
    }

    /** @return \App\Domain\MixingConsole\CompatibleConsole[] */
    private function compatibleConsoles(string $stageboxArticleId): array
    {
        try {
            return $this->queries->ask(new \App\Application\MixingConsole\Query\GetCompatibleConsoles($stageboxArticleId));
        } catch (\PDOException) {
            return [];
        }
    }

    private function mixingConsoleFormData(): ?\App\Application\MixingConsole\Query\MixingConsoleFormData
    {
        try {
            return $this->queries->ask(new \App\Application\MixingConsole\Query\GetMixingConsoleFormData());
        } catch (\PDOException) {
            return null;
        }
    }

    private function articleDigitalStagebox(string $articleId): ?\App\Application\DigitalStagebox\Query\ArticleDigitalStageboxDetail
    {
        try {
            return $this->queries->ask(new \App\Application\DigitalStagebox\Query\GetArticleDigitalStagebox($articleId));
        } catch (\PDOException) {
            return null; // Migration 152 noch nicht eingespielt
        }
    }

    private function digitalStageboxSettings(): ?\App\Application\DigitalStagebox\Query\DigitalStageboxSettings
    {
        try {
            return $this->queries->ask(new \App\Application\DigitalStagebox\Query\GetDigitalStageboxSettings());
        } catch (\PDOException) {
            return null;
        }
    }

    /** First cable type marked as analog multicore (migration 157), if any. */
    private function firstAnalogMulticoreCableTypeId(): ?string
    {
        foreach ($this->cableSettings()?->types ?? [] as $cableType) {
            if ($cableType->isAnalogMulticore) {
                return $cableType->id;
            }
        }

        return null;
    }

    private function articleCable(string $articleId): ?\App\Application\Cable\Query\ArticleCableDetail
    {
        try {
            return $this->queries->ask(new \App\Application\Cable\Query\GetArticleCable($articleId));
        } catch (\PDOException) {
            return null; // Migration 125 noch nicht eingespielt
        }
    }

    private function cableSettings(): ?\App\Application\Cable\Query\CableSettings
    {
        try {
            return $this->queries->ask(new \App\Application\Cable\Query\GetCableSettings());
        } catch (\PDOException) {
            return null;
        }
    }

    /**
     * Bundles, in denen dieser Artikel als Bestandteil steckt (für die
     * Detailseite).
     *
     * @return list<array{id: string, label: string}>
     */
    private function containingBundles(string $articleId): array
    {
        if ($this->bundleComponents === null) {
            return [];
        }

        $bundles = [];
        $bundleIds = array_values(array_unique(array_merge(
            $this->bundleComponents->findBundleIdsContaining($articleId),
            $this->bundleComponents->findBundleIdsWithAlternative($articleId), // auch als Alternative (Migration 111)
        )));
        foreach ($bundleIds as $bundleId) {
            try {
                $bundleDetail = $this->queries->ask(new GetArticle($bundleId));
                $bundles[] = ['id' => $bundleId, 'label' => ArticleDisplayName::of($bundleDetail->article, $bundleDetail->manufacturer)];
            } catch (NotFoundException) {
            }
        }

        return $bundles;
    }

    /** @return array<int, array{article_id: string, quantity: string, alternative_ids: string}> */
    private function bundleComponentsFromRequest(Request $request): array
    {
        $articleIds = $request->post['bundle_component_article_id'] ?? [];
        $quantities = $request->post['bundle_component_quantity'] ?? [];
        // Migration 111: kommagetrennte Alternativartikel je Zeile.
        $alternatives = $request->post['bundle_component_alternatives'] ?? [];
        $rows = [];
        foreach ((array) $articleIds as $i => $articleId) {
            $rows[] = [
                'article_id' => (string) $articleId,
                'quantity' => (string) ($quantities[$i] ?? '1'),
                'alternative_ids' => (string) ($alternatives[$i] ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * Bestandteile eines Bundles mit Anzeige-Label ("Hersteller Name") für
     * Formular und Detailseite.
     *
     * @return list<array{article_id: string, label: string, quantity: int, alternatives: list<array{article_id: string, label: string}>}>
     */
    private function bundleComponentRows(string $bundleArticleId): array
    {
        if ($this->bundleComponents === null) {
            return [];
        }

        $rows = [];
        foreach ($this->bundleComponents->findByBundle($bundleArticleId) as $component) {
            $rows[] = [
                'article_id' => $component->componentArticleId,
                'label' => $this->articleLabel($component->componentArticleId) ?? $component->componentArticleId,
                'quantity' => $component->quantity,
                'alternatives' => $this->alternativeRows($component->alternativeArticleIds),
            ];
        }

        return $rows;
    }

    /**
     * @param string[] $articleIds
     * @return list<array{article_id: string, label: string}>
     */
    private function alternativeRows(array $articleIds): array
    {
        $rows = [];
        foreach ($articleIds as $articleId) {
            $label = $this->articleLabel($articleId);
            if ($label !== null) {
                $rows[] = ['article_id' => $articleId, 'label' => $label];
            }
        }

        return $rows;
    }

    /** "Hersteller Name" eines Artikels, null wenn er nicht (mehr) existiert. */
    private function articleLabel(string $articleId): ?string
    {
        try {
            $detail = $this->queries->ask(new GetArticle($articleId));

            return ArticleDisplayName::of($detail->article, $detail->manufacturer);
        } catch (NotFoundException) {
            return null;
        }
    }

    private function nullIfEmpty(?string $value): ?string
    {
        return $value === null || $value === '' ? null : $value;
    }
}
