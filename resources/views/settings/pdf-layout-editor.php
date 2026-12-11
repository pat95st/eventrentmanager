<?php
/**
 * Visueller PDF-Vorlagen-Editor (siehe PdfLayoutSettingsController,
 * App\Domain\Settings\PdfLayout\PdfLayoutBlueprint), aufgebaut wie die
 * Seitenansicht einer Textverarbeitung: eine A4-Seite mit Seitenrändern
 * als Hilfslinien, die Blöcke als Rahmen mit Beispielinhalt (Logo, Titel,
 * Adressen, Infoblock …), die man verschieben und an den Griffen in der
 * Größe ändern kann, rechts die Formatierung des gewählten Rahmens.
 *
 * Model (mirrors App\Infrastructure\Pdf\HeaderFrames): every block is a
 * frame at its own position — the saved one or its default — and the body
 * (intro text, item table, totals, closing text) starts below the lowest
 * frame. The page is drawn by the script from the model in mm, so zooming
 * only changes the scale. Saved are only blocks with an own position, as a
 * form-encoded "positions[<key>][x]=…" request (Request has no JSON body
 * parser).
 *
 * @var \App\Domain\Settings\PdfLayout\PdfDocumentType $documentType
 * @var array<string, \App\Domain\Settings\PdfLayout\PdfLayoutElementDefinition> $elements
 * @var \App\Domain\Settings\PdfLayout\PdfLayoutSettings $settings
 * @var float $marginMm
 * @var bool $continuation layout of the continuation pages (page 2 onwards)
 * @var bool $hasContinuation
 * @var array{logoUrl: ?string, logoLeft: bool, accent: string, returnLine: string, taxLine: string} $sample
 * @var bool $footerCustom
 * @var list<string> $footerColumns
 * @var array<string, string> $footerErrors
 * @var array<string, string|null> $footerValues
 * @var array<string, string> $infoErrors
 */

use App\Domain\Settings\DocumentFooterSettings;
use App\Domain\Settings\PdfLayout\InfoBlockSettings;
use App\Domain\Settings\PdfLayout\PdfDocumentType;

use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\t;

$isLetter = in_array($documentType, [PdfDocumentType::Invoice, PdfDocumentType::Offer, PdfDocumentType::OrderConfirmation], true);
$hasFooter = $isLetter || $documentType === PdfDocumentType::Dunning;

// Sample content of the blocks (what the documents print there).
$customerLines = ['Muster Veranstaltungen GmbH', 'z. Hd. Erika Musterfrau', 'Musterstraße 1', '12345 Musterstadt'];
$infoLines = match ($documentType) {
    PdfDocumentType::Invoice => ['Rechnungsnummer: RE-2026-0042', 'Rechnungsdatum: 01.12.2026', 'Fällig am: 15.12.2026', 'Ort: Stadthalle Musterstadt', 'Leistungszeitraum: 20.11.2026 - 22.11.2026'],
    PdfDocumentType::Offer => ['Angebotsnummer: AN-2026-0042', 'Datum: 01.12.2026', 'Gültig bis: 15.12.2026', 'Ort: Stadthalle Musterstadt', 'Zeitraum: 20.11.2026 - 22.11.2026'],
    PdfDocumentType::OrderConfirmation => ['Auftragsbestätigungsnummer: AB-2026-0042', 'Datum: 01.12.2026', 'Ort: Stadthalle Musterstadt', 'Zeitraum: 20.11.2026 - 22.11.2026'],
    PdfDocumentType::PackingList => ['Veranstaltung: Sommerfest', 'Kunde: Muster Veranstaltungen GmbH', 'Ort: Stadthalle Musterstadt', 'Zeitraum: 20.11.2026 - 22.11.2026'],
    default => [],
};
// Sample placeholder values of the info block (see InfoBlockSettings::placeholdersFor()).
$sampleCommon = [
    'kunde' => 'Muster Veranstaltungen GmbH',
    'kundennummer' => 'K-10023',
    'veranstaltungsort' => 'Stadthalle Musterstadt',
    'zeitraum' => '20.11.2026 - 22.11.2026',
    'beginn' => '20.11.2026',
    'ende' => '22.11.2026',
    'steuernummer' => $footerValues['steuernummer'] ?? null,
    'ust_id' => $footerValues['ust_id'] ?? null,
    'anmerkung' => null,
];
$sampleValues = match ($documentType) {
    PdfDocumentType::Invoice => ['nummer' => 'RE-2026-0042', 'datum' => '01.12.2026', 'faellig_am' => '15.12.2026', 'auftragsdatum' => '24.11.2026', 'zahlungsziel' => '14 Tage', 'referenz' => 'PO-4711'] + $sampleCommon,
    PdfDocumentType::Offer => ['nummer' => 'AN-2026-0042', 'datum' => '01.12.2026', 'gueltig_bis' => '15.12.2026'] + $sampleCommon,
    PdfDocumentType::OrderConfirmation => ['nummer' => 'AB-2026-0042', 'datum' => '01.12.2026'] + $sampleCommon,
    PdfDocumentType::Dunning => ['nummer' => 'MA-2026-0007', 'datum' => '20.12.2026', 'mahnstufe' => '1. Mahnung', 'rechnungsnummer' => 'RE-2026-0042', 'rechnungsdatum' => '01.12.2026', 'faellig_am' => '15.12.2026'] + $sampleCommon,
    PdfDocumentType::PackingList => ['veranstaltung' => 'Sommerfest'] + $sampleCommon,
    PdfDocumentType::PriceList => [],
};
$infoBlock = $settings->infoBlock;
$hasInfoBlock = InfoBlockSettings::supports($documentType);
$supportsNumberInTitle = InfoBlockSettings::supportsNumberInTitle($documentType);
$infoPlaceholders = InfoBlockSettings::placeholdersFor($documentType);
$infoLinesText = implode("\n", $infoBlock->lines ?? InfoBlockSettings::defaultLinesFor($documentType));

$title = match ($documentType) {
    PdfDocumentType::Invoice => 'Rechnung',
    PdfDocumentType::Offer => 'Angebot',
    PdfDocumentType::OrderConfirmation => 'Auftragsbestätigung',
    PdfDocumentType::Dunning => 'Mahnung: 1. Mahnung',
    PdfDocumentType::PackingList => 'Packliste',
    PdfDocumentType::PriceList => 'Preisliste',
};
$content = [
    'logo' => [],
    'page_number' => ['lines' => ['Seite 1']],
    'title' => ['lines' => [$title], 'bold' => true, 'accent' => $isLetter]
        + ($documentType === PdfDocumentType::PriceList ? ['tail' => ['lines' => ['Preise pro Einsatztag in Euro, netto'], 'fontSize' => 10.0, 'gapPt' => 26.0, 'lineHeightPt' => 16.0]] : []),
    'return_address' => ['lines' => [$sample['returnLine'] !== '' ? $sample['returnLine'] : 'Firma, Straße, PLZ Ort'], 'underline' => true],
    'customer_address' => ['lines' => $customerLines],
    'info_lines' => ['lines' => $infoLines], // filled by infoContent() in the script
    'intro_text' => ['lines' => ['Sehr geehrte Damen und Herren,', 'vielen Dank für Ihre Anfrage. Gerne berechnen wir Ihnen die folgenden Leistungen für Ihre Veranstaltung:']],
    'closing_text' => ['lines' => ['Wir bedanken uns für Ihren Auftrag und freuen uns auf die weitere Zusammenarbeit.', 'Mit freundlichen Grüßen']],
    // QR code blocks: caption next to the code, see App\Infrastructure\Pdf\QrCodePdfBlock
    'payment_qr' => ['lines' => ['Bequem per Banking-App bezahlen', 'Betrag: 1.234,56 €', 'Verwendungszweck: Rechnung RE-2026-0042']],
    'acceptance_qr' => ['lines' => ['Angebot online annehmen', 'QR-Code scannen oder Link aufrufen']],
];

$pageSettings = $continuation ? $settings->continuation() : $settings;
if ($continuation) {
    // Continuation pages: no address window, no info block (see *PdfGenerator::drawHeader()).
    $content['title'] = ['lines' => [$title . ' (Fortsetzung)'], 'bold' => true, 'accent' => $isLetter]
        + ($documentType === PdfDocumentType::PackingList ? ['tail' => ['lines' => ['Sommerfest'], 'fontSize' => 10.0, 'gapPt' => 26.0, 'lineHeightPt' => 14.0]] : []);
    $content['page_number'] = ['lines' => ['Seite 2']];
}
$model = [];
foreach ($elements as $key => $definition) {
    $position = $pageSettings->get($key);
    $model[] = [
        'key' => $key,
        'label' => $definition->label,
        'customized' => $position !== null,
        'hidden' => $pageSettings->isHidden($key, $definition->hiddenByDefault),
        'x' => $position?->xMm ?? $definition->defaultXMm,
        'y' => $position?->yMm ?? $definition->defaultYMm,
        'width' => $position !== null || $definition->isQrCode ? $position?->widthMm : $definition->defaultWidthMm,
        'fontSize' => $position?->fontSize ?? $definition->defaultFontSize,
        'def' => [
            'x' => $definition->defaultXMm,
            'y' => $definition->defaultYMm,
            'width' => $definition->defaultWidthMm,
            'fontSize' => $definition->defaultFontSize,
            'hidden' => $definition->hiddenByDefault,
        ],
        'supportsFontSize' => $definition->supportsFontSize,
        'anchor' => $definition->anchor,
        'shiftPt' => $definition->baselineShiftPt,
        'lineHeightPt' => $definition->lineHeightPt,
        'resize' => $definition->resize,
        'flows' => $definition->flowsWhenAutomatic,
        'qr' => $definition->isQrCode,
        'follows' => $definition->followsKey,
        'followOffsetPt' => $definition->followOffsetPt,
        'content' => $content[$key] ?? ['lines' => [$definition->label]],
    ];
}
$config = [
    'documentType' => $documentType->value,
    'continuation' => $continuation,
    'marginMm' => $marginMm,
    'isLetter' => $isLetter,
    'hasFooter' => $hasFooter,
    'hasTable' => true,
    'dunning' => $documentType === PdfDocumentType::Dunning,
    'info' => [
        'autoLines' => $infoLines,
        // the automatic block starts with the number line, dropped when the number follows the title
        'autoStartsWithNumber' => $supportsNumberInTitle,
        'defaultLines' => InfoBlockSettings::defaultLinesFor($documentType),
        'placeholders' => array_keys($infoPlaceholders),
        'values' => $sampleValues,
        'taxLine' => $documentType === PdfDocumentType::Invoice ? $sample['taxLine'] : '',
        'title' => $title,
        'columnGapPt' => \App\Infrastructure\Pdf\InfoBlock::COLUMN_GAP_PT,
        'maxLabelShare' => \App\Infrastructure\Pdf\InfoBlock::MAX_LABEL_SHARE,
    ],
    'logoUrl' => $sample['logoUrl'],
    'accent' => $sample['accent'],
    'elements' => $model,
    'labels' => [
        'auto' => t('settings.pdf_layout.status_auto'),
        'custom' => t('settings.pdf_layout.status_custom'),
        'unsaved' => t('settings.pdf_layout.unsaved'),
        'saved' => t('settings.pdf_layout.saved'),
        'error' => t('settings.pdf_layout.error_generic'),
        'invalid' => t('settings.pdf_layout.info.invalid'),
        'body' => t('settings.pdf_layout.body_start'),
        'hidden' => t('settings.pdf_layout.status_hidden'),
    ],
];
$inputClass = 'w-full rounded-md border border-slate-300 px-2 py-1 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-950';
?>
<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
    <div>
        <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100"><?= e(t('settings.pdf_layout.title')) ?></h1>
        <p class="max-w-3xl text-sm text-slate-500 dark:text-slate-400"><?= e(t('settings.pdf_layout.subtitle')) ?></p>
    </div>
    <div class="flex flex-wrap gap-1 rounded-md border border-slate-200 bg-white p-1 dark:border-slate-800 dark:bg-slate-900">
        <?php foreach (PdfDocumentType::cases() as $case): ?>
            <a href="/einstellungen/pdf-layout?typ=<?= e($case->value) ?>"
               class="rounded px-3 py-1.5 text-sm font-medium transition-colors <?= $case === $documentType ? 'bg-brand-600 text-white' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' ?>"
            ><?= e($case->label()) ?></a>
        <?php endforeach; ?>
    </div>
</div>
<?php if ($hasContinuation): ?>
<div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
    <span class="text-slate-500 dark:text-slate-400"><?= e(t('settings.pdf_layout.page_label')) ?></span>
    <div class="flex gap-1 rounded-md border border-slate-200 bg-white p-1 dark:border-slate-800 dark:bg-slate-900">
        <?php foreach ([false => t('settings.pdf_layout.page_first'), true => t('settings.pdf_layout.page_next')] as $isNext => $pageLabel): ?>
            <a href="/einstellungen/pdf-layout?typ=<?= e($documentType->value) ?><?= $isNext ? '&amp;seite=folge' : '' ?>"
               class="rounded px-3 py-1 font-medium transition-colors <?= (bool) $isNext === $continuation ? 'bg-brand-600 text-white' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' ?>"
            ><?= e($pageLabel) ?></a>
        <?php endforeach; ?>
    </div>
    <?php if ($continuation): ?><span class="text-xs text-slate-400 dark:text-slate-500"><?= e(t('settings.pdf_layout.page_next_hint')) ?></span><?php endif; ?>
</div>
<?php endif; ?>

<!-- Toolbar -->
<div class="mb-3 flex flex-wrap items-center gap-3 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-800 dark:bg-slate-900">
    <label class="flex items-center gap-2 text-slate-600 dark:text-slate-300">
        <?= e(t('settings.pdf_layout.zoom')) ?>
        <select id="layout-zoom" class="rounded-md border border-slate-300 px-2 py-1 text-sm dark:border-slate-700 dark:bg-slate-950">
            <option value="fit"><?= e(t('settings.pdf_layout.zoom_fit')) ?></option>
            <option value="0.75">75 %</option>
            <option value="1">100 %</option>
            <option value="1.25">125 %</option>
            <option value="1.5">150 %</option>
        </select>
    </label>
    <label class="flex items-center gap-2 text-slate-600 dark:text-slate-300">
        <input type="checkbox" id="layout-guides" checked class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
        <?= e(t('settings.pdf_layout.guides')) ?>
    </label>
    <label class="flex items-center gap-2 text-slate-600 dark:text-slate-300">
        <input type="checkbox" id="layout-snap" checked class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
        <?= e(t('settings.pdf_layout.snap')) ?>
    </label>
    <div class="ml-auto flex items-center gap-2">
        <span id="pdf-layout-flash" class="hidden rounded-md px-3 py-1 text-xs"></span>
        <button type="button" id="pdf-layout-copy-toggle" aria-expanded="false" aria-controls="pdf-layout-copy" class="rounded-md border border-slate-300 px-3 py-1.5 font-medium text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"><?= e(t('settings.pdf_layout.copy.button')) ?></button>
        <button type="button" id="pdf-layout-reset-all" class="rounded-md border border-slate-300 px-3 py-1.5 font-medium text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"><?= e(t('settings.pdf_layout.reset_all')) ?></button>
        <button type="button" id="pdf-layout-save" class="rounded-md bg-brand-600 px-4 py-1.5 font-medium text-white hover:bg-brand-700"><?= e(t('settings.pdf_layout.save')) ?></button>
    </div>
</div>

<?php $otherTypes = array_values(array_filter(PdfDocumentType::cases(), static fn (PdfDocumentType $case) => $case !== $documentType)); ?>
<div id="pdf-layout-copy" class="mb-3 hidden rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
    <p class="mb-3 max-w-3xl text-xs text-slate-500 dark:text-slate-400"><?= e(t('settings.pdf_layout.copy.hint')) ?></p>
    <div class="grid gap-4 md:grid-cols-2">
        <form method="post" action="/einstellungen/pdf-layout/uebertragen?typ=<?= e($documentType->value) ?>" data-copy-form="<?= e(t('settings.pdf_layout.copy.confirm_from')) ?>" class="space-y-2">
            <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">
            <input type="hidden" name="targets[]" value="<?= e($documentType->value) ?>">
            <label class="block font-medium text-slate-700 dark:text-slate-300" for="copy-source"><?= e(t('settings.pdf_layout.copy.from', ['type' => $documentType->label()])) ?></label>
            <div class="flex gap-2">
                <select id="copy-source" name="source" class="rounded-md border border-slate-300 px-2 py-1 text-sm dark:border-slate-700 dark:bg-slate-950">
                    <?php foreach ($otherTypes as $case): ?>
                        <option value="<?= e($case->value) ?>"><?= e($case->label()) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="rounded-md bg-brand-600 px-3 py-1 font-medium text-white hover:bg-brand-700"><?= e(t('settings.pdf_layout.copy.from_submit')) ?></button>
            </div>
        </form>
        <form method="post" action="/einstellungen/pdf-layout/uebertragen?typ=<?= e($documentType->value) ?>" data-copy-form="<?= e(t('settings.pdf_layout.copy.confirm_to')) ?>" class="space-y-2">
            <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">
            <input type="hidden" name="source" value="<?= e($documentType->value) ?>">
            <p class="font-medium text-slate-700 dark:text-slate-300"><?= e(t('settings.pdf_layout.copy.to', ['type' => $documentType->label()])) ?></p>
            <div class="flex flex-wrap gap-x-4 gap-y-1">
                <?php foreach ($otherTypes as $case): ?>
                    <label class="flex items-center gap-1.5 text-slate-600 dark:text-slate-300">
                        <input type="checkbox" name="targets[]" value="<?= e($case->value) ?>" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                        <?= e($case->label()) ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <button type="submit" class="rounded-md bg-brand-600 px-3 py-1 font-medium text-white hover:bg-brand-700"><?= e(t('settings.pdf_layout.copy.to_submit')) ?></button>
        </form>
    </div>
</div>

<div class="flex w-full flex-col items-start gap-4 lg:flex-row">
    <!-- Page view -->
    <div id="layout-viewport" class="w-full min-w-0 flex-1 overflow-auto rounded-lg bg-slate-200 p-6 dark:bg-slate-800" style="max-height: calc(100vh - 12rem);">
        <div id="layout-page" class="relative mx-auto select-none bg-white text-black shadow-lg outline-none" style="font-family: Helvetica, Arial, sans-serif;" tabindex="0"></div>
    </div>

    <!-- Formatting -->
    <aside class="w-full shrink-0 space-y-4 lg:sticky lg:top-4 lg:max-h-[calc(100vh-2rem)] lg:w-80 lg:overflow-y-auto">
        <section id="format-panel" class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-2 text-sm font-semibold text-slate-800 dark:text-slate-200"><?= e(t('settings.pdf_layout.formatting')) ?></h2>
            <p data-empty class="text-xs text-slate-500 dark:text-slate-400"><?= e(t('settings.pdf_layout.select_hint')) ?></p>
            <div data-form class="hidden space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <span data-label class="font-medium text-slate-800 dark:text-slate-200"></span>
                    <span data-status class="rounded px-1.5 py-0.5 text-[10px] font-medium"></span>
                </div>
                <label class="flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300">
                    <input type="checkbox" data-field="hidden" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500"> <?= e(t('settings.pdf_layout.hide_element')) ?>
                </label>
                <div class="grid grid-cols-2 gap-2">
                    <label class="text-xs text-slate-500 dark:text-slate-400"><?= e(t('settings.pdf_layout.x_label')) ?>
                        <input type="number" step="0.5" data-field="x" class="<?= $inputClass ?>"></label>
                    <label class="text-xs text-slate-500 dark:text-slate-400"><?= e(t('settings.pdf_layout.y_label')) ?>
                        <input type="number" step="0.5" data-field="y" class="<?= $inputClass ?>"></label>
                </div>
                <div data-width-row>
                    <label class="text-xs text-slate-500 dark:text-slate-400"><?= e(t('settings.pdf_layout.width_label')) ?>
                        <input type="number" step="0.5" min="10" max="190" data-field="width" class="<?= $inputClass ?>"></label>
                    <label data-auto-width-row class="mt-1 flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                        <input type="checkbox" data-field="autoWidth" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500"> <?= e(t('settings.pdf_layout.auto_width')) ?>
                    </label>
                </div>
                <div data-font-row>
                    <span class="text-xs text-slate-500 dark:text-slate-400"><?= e(t('settings.pdf_layout.font_size_label')) ?></span>
                    <div class="mt-1 flex items-center gap-1">
                        <button type="button" data-font-step="-0.5" class="rounded border border-slate-300 px-2 py-1 dark:border-slate-700">A−</button>
                        <input type="number" step="0.5" min="4" max="72" data-field="fontSize" class="<?= $inputClass ?> w-20">
                        <span class="text-xs text-slate-400">pt</span>
                        <button type="button" data-font-step="0.5" class="rounded border border-slate-300 px-2 py-1 dark:border-slate-700">A+</button>
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-1" data-align-row>
                    <button type="button" data-align="left" class="rounded border border-slate-300 px-2 py-1 text-xs dark:border-slate-700"><?= e(t('settings.pdf_layout.align_left')) ?></button>
                    <button type="button" data-align="center" class="rounded border border-slate-300 px-2 py-1 text-xs dark:border-slate-700"><?= e(t('settings.pdf_layout.align_center')) ?></button>
                    <button type="button" data-align="right" class="rounded border border-slate-300 px-2 py-1 text-xs dark:border-slate-700"><?= e(t('settings.pdf_layout.align_right')) ?></button>
                </div>
                <button type="button" data-reset class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"><?= e(t('settings.pdf_layout.reset_element')) ?></button>
                <p data-flow-hint class="hidden text-xs text-slate-400 dark:text-slate-500"><?= e(t('settings.pdf_layout.flow_hint')) ?></p>
                <p data-qr-hint class="hidden text-xs text-slate-400 dark:text-slate-500"><?= e(t('settings.pdf_layout.qr_hint')) ?></p>
            </div>
        </section>

        <?php if ($hasInfoBlock): ?>
        <section id="infoblock" class="space-y-3 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <div>
                <h2 class="text-sm font-semibold text-slate-800 dark:text-slate-200"><?= e(t('settings.pdf_layout.info.title')) ?></h2>
                <p class="text-xs text-slate-500 dark:text-slate-400"><?= e(t('settings.pdf_layout.info.subtitle')) ?></p>
            </div>
            <div>
                <span class="text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('settings.pdf_layout.info.content')) ?></span>
                <div class="mt-1 flex flex-wrap gap-3">
                    <label class="flex items-center gap-1.5"><input type="radio" name="info_mode" value="auto" <?= $infoBlock->isCustom() ? '' : 'checked' ?> class="text-brand-600 focus:ring-brand-500"> <?= e(t('settings.pdf_layout.info.mode_auto')) ?></label>
                    <label class="flex items-center gap-1.5"><input type="radio" name="info_mode" value="custom" <?= $infoBlock->isCustom() ? 'checked' : '' ?> class="text-brand-600 focus:ring-brand-500"> <?= e(t('settings.pdf_layout.info.mode_custom')) ?></label>
                </div>
            </div>
            <div data-info-custom class="<?= $infoBlock->isCustom() ? '' : 'hidden' ?> space-y-2">
                <textarea id="info-lines" rows="8" spellcheck="false" aria-label="<?= e(t('settings.pdf_layout.info.lines')) ?>"
                          class="w-full rounded-md border border-slate-300 px-2 py-1.5 font-mono text-xs focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-950"><?= e($infoLinesText) ?></textarea>
                <p data-info-error="info_lines_text" class="hidden text-xs text-red-600 dark:text-red-400"></p>
                <p class="text-xs text-slate-400 dark:text-slate-500"><?= e(t('settings.pdf_layout.info.lines_hint', ['max' => (string) InfoBlockSettings::MAX_LINES])) ?></p>
                <button type="button" id="info-load-default" class="text-xs font-medium text-brand-700 hover:underline dark:text-brand-400"><?= e(t('settings.pdf_layout.info.load_default')) ?></button>
                <details class="text-xs text-slate-500 dark:text-slate-400">
                    <summary class="cursor-pointer font-medium text-slate-600 dark:text-slate-300"><?= e(t('settings.pdf_layout.footer.placeholders')) ?></summary>
                    <table class="mt-2">
                        <?php foreach ($infoPlaceholders as $name => $description): ?>
                            <tr>
                                <td class="pr-2 align-top font-mono"><button type="button" data-info-placeholder="<?= e($name) ?>" class="text-brand-700 hover:underline dark:text-brand-400">{<?= e($name) ?>}</button></td>
                                <td class="align-top"><?= e($description) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </details>
            </div>
            <div>
                <span class="text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('settings.pdf_layout.info.style')) ?></span>
                <div class="mt-1 flex flex-wrap gap-3">
                    <label class="flex items-center gap-1.5"><input type="radio" name="info_style" value="lines" <?= $infoBlock->isTable() ? '' : 'checked' ?> class="text-brand-600 focus:ring-brand-500"> <?= e(t('settings.pdf_layout.info.style_lines')) ?></label>
                    <label class="flex items-center gap-1.5"><input type="radio" name="info_style" value="table" <?= $infoBlock->isTable() ? 'checked' : '' ?> class="text-brand-600 focus:ring-brand-500"> <?= e(t('settings.pdf_layout.info.style_table')) ?></label>
                </div>
            </div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('settings.pdf_layout.info.heading')) ?>
                <input type="text" id="info-heading" maxlength="<?= InfoBlockSettings::MAX_HEADING_LENGTH ?>" value="<?= e((string) $infoBlock->heading) ?>" placeholder="<?= e(t('settings.pdf_layout.info.heading_placeholder')) ?>" class="<?= $inputClass ?> mt-1 font-normal">
            </label>
            <p data-info-error="info_heading" class="hidden text-xs text-red-600 dark:text-red-400"></p>
            <?php if ($supportsNumberInTitle): ?>
                <label class="flex items-start gap-2 text-xs text-slate-600 dark:text-slate-300">
                    <input type="checkbox" id="info-number-in-title" <?= $infoBlock->numberInTitle ? 'checked' : '' ?> class="mt-0.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                    <span><?= e(t('settings.pdf_layout.info.number_in_title')) ?></span>
                </label>
            <?php endif; ?>
            <p class="text-xs text-slate-400 dark:text-slate-500"><?= e(t('settings.pdf_layout.info.save_hint')) ?></p>
        </section>
        <?php endif; ?>

        <section class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-2 text-sm font-semibold text-slate-800 dark:text-slate-200"><?= e(t('settings.pdf_layout.blocks')) ?></h2>
            <ul id="layout-block-list" class="space-y-1"></ul>
            <p class="mt-3 text-xs text-slate-400 dark:text-slate-500"><?= e(t('settings.pdf_layout.legend')) ?></p>
        </section>
    </aside>
</div>

<?php
$footerColumnError = static fn (int $i): ?string => $footerErrors['column_' . $i] ?? null;
?>
<form id="fusszeile" method="post" action="/einstellungen/pdf-layout/fusszeile?typ=<?= e($documentType->value) ?>" class="mt-8 space-y-4 rounded-lg border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
    <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">
    <div>
        <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100"><?= e(t('settings.pdf_layout.footer.title')) ?></h2>
        <p class="max-w-3xl text-sm text-slate-500 dark:text-slate-400"><?= e(t('settings.pdf_layout.footer.subtitle')) ?></p>
    </div>

    <div class="flex flex-wrap gap-4 text-sm">
        <label class="flex items-center gap-2">
            <input type="radio" name="footer_mode" value="auto" <?= $footerCustom ? '' : 'checked' ?> class="text-brand-600 focus:ring-brand-500">
            <?= e(t('settings.pdf_layout.footer.mode_auto')) ?>
        </label>
        <label class="flex items-center gap-2">
            <input type="radio" name="footer_mode" value="custom" <?= $footerCustom ? 'checked' : '' ?> class="text-brand-600 focus:ring-brand-500">
            <?= e(t('settings.pdf_layout.footer.mode_custom')) ?>
        </label>
    </div>
    <?php if (isset($footerErrors['columns'])): ?><p class="text-xs text-red-600 dark:text-red-400"><?= e($footerErrors['columns']) ?></p><?php endif; ?>

    <div data-footer-columns class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <?php foreach ($footerColumns as $i => $column): ?>
            <div>
                <label for="footer_column_<?= $i ?>" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('settings.pdf_layout.footer.column', ['n' => (string) ($i + 1)])) ?></label>
                <textarea id="footer_column_<?= $i ?>" name="footer_column_<?= $i ?>" rows="<?= DocumentFooterSettings::MAX_LINES ?>" data-footer-column
                          class="mt-1 w-full rounded-md border <?= $footerColumnError($i) !== null ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-2 py-1.5 font-mono text-xs focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:bg-slate-950"><?= e($column) ?></textarea>
                <?php if ($footerColumnError($i) !== null): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($footerColumnError($i)) ?></p><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="flex flex-wrap items-center gap-3">
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700"><?= e(t('settings.pdf_layout.footer.save')) ?></button>
        <button type="button" id="footer-load-default" class="rounded-md border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"><?= e(t('settings.pdf_layout.footer.load_default')) ?></button>
    </div>

    <details class="text-xs text-slate-500 dark:text-slate-400">
        <summary class="cursor-pointer font-medium text-slate-600 dark:text-slate-300"><?= e(t('settings.pdf_layout.footer.placeholders')) ?></summary>
        <p class="mt-2"><?= e(t('settings.pdf_layout.footer.placeholders_hint', ['max' => (string) DocumentFooterSettings::MAX_LINES])) ?></p>
        <table class="mt-2">
            <?php foreach (DocumentFooterSettings::PLACEHOLDERS as $name => $description): ?>
                <tr>
                    <td class="pr-3 font-mono"><button type="button" data-insert-placeholder="<?= e($name) ?>" class="text-brand-700 hover:underline dark:text-brand-400">{<?= e($name) ?>}</button></td>
                    <td class="pr-3"><?= e($description) ?></td>
                    <td class="text-slate-400"><?= e((string) ($footerValues[$name] ?? '')) ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </details>
</form>

<script>
(function () {
    var config = <?= json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) ?>;
    var PT = 25.4 / 72;          // mm per pt
    var PAGE_W = 210;
    var PAGE_H = 297;
    var ASCENT = 0.905;          // Helvetica/Arial ascent (share of the font size)
    var CONTENT = 1.117;         // ascent + descent
    var DESCENT = 0.25;          // App\Infrastructure\Pdf\HeaderFrames::DESCENT
    var SNAP_MM = 1.5;
    var FOOTER_TOP_MM = PAGE_H - 78 * PT; // DocumentFooter::TOP_Y
    var margin = config.marginMm;

    var page = document.getElementById('layout-page');
    var viewport = document.getElementById('layout-viewport');
    var panel = document.getElementById('format-panel');
    var list = document.getElementById('layout-block-list');
    var zoomSelect = document.getElementById('layout-zoom');
    var guidesToggle = document.getElementById('layout-guides');
    var snapToggle = document.getElementById('layout-snap');
    var saveUrl = '/einstellungen/pdf-layout?typ=' + encodeURIComponent(config.documentType) + (config.continuation ? '&seite=folge' : '');

    var pxPerMm = 3;
    var elements = config.elements;
    var byKey = {};
    elements.forEach(function (el) { byKey[el.key] = el; });
    var selectedKey = null;
    var dirty = false;
    var logoRatio = 120 / 50; // until the logo image is loaded
    var geometry = {};        // key => {x, y, w, h, top} in mm, filled by layout()
    var snapLines = [];

    var measure = document.createElement('canvas').getContext('2d');
    function textWidthMm(text, fontSizePt, bold) {
        measure.font = (bold ? 'bold ' : '') + '100px Helvetica, Arial, sans-serif';
        return measure.measureText(text).width / 100 * fontSizePt * PT;
    }

    // Word wrap like HeaderFrames::wrapLines().
    function wrap(lines, widthMm, fontSizePt, bold) {
        if (!widthMm) {
            return lines.slice();
        }
        var out = [];
        lines.forEach(function (line) {
            var current = '';
            line.trim().split(/\s+/).forEach(function (word) {
                var candidate = current === '' ? word : current + ' ' + word;
                if (current !== '' && textWidthMm(candidate, fontSizePt, bold) > widthMm) {
                    out.push(current);
                    current = word;
                } else {
                    current = candidate;
                }
            });
            out.push(current);
        });

        return out;
    }

    function fontSize(el) {
        return parseFloat(el.fontSize || el.def.fontSize || 10);
    }

    function isFlowing(el) {
        return el.flows && !el.customized;
    }

    // ---- Layout: positions and sizes of all frames in mm ------------------

    // Rows of the info block, mirrors App\Infrastructure\Pdf\InfoBlock::draw().
    function infoRows(el, baseline) {
        var fs = fontSize(el);
        var step = Math.max(14, fs * 1.4) * PT;
        var width = el.width ? parseFloat(el.width) : null;
        var rows = [];
        var c = el.content;
        function add(text, dx, bold) {
            rows.push({ text: text, size: fs, bold: !!bold, dx: dx || 0, baseline: baseline });
        }
        if (c.heading) {
            wrap([c.heading], width, fs, true).forEach(function (text) { add(text, 0, true); baseline += step; });
            baseline += step * 0.25;
        }
        if (!c.table) {
            wrap(c.lines, width, fs, false).forEach(function (text) { add(text); baseline += step; });
        } else {
            var split = c.lines.map(function (line) {
                var pos = line.indexOf(': ');
                return pos < 0 ? [null, line] : [line.slice(0, pos + 1), line.slice(pos + 2).trim()];
            });
            var labelWidth = 0;
            split.forEach(function (pair) {
                if (pair[0] !== null) {
                    labelWidth = Math.max(labelWidth, textWidthMm(pair[0], fs, false));
                }
            });
            if (width) {
                labelWidth = Math.min(labelWidth, width * config.info.maxLabelShare);
            }
            var gap = config.info.columnGapPt * PT;
            var valueWidth = width ? Math.max(10 * PT, width - labelWidth - gap) : null;
            split.forEach(function (pair) {
                if (pair[0] === null) {
                    wrap([pair[1]], width, fs, false).forEach(function (text) { add(text); baseline += step; });
                    return;
                }
                var labels = wrap([pair[0]], width ? labelWidth : null, fs, false);
                var values = pair[1] !== '' ? wrap([pair[1]], valueWidth, fs, false) : [];
                for (var i = 0; i < Math.max(labels.length, values.length); i++) {
                    if (labels[i]) { add(labels[i]); }
                    if (values[i]) { add(values[i], labelWidth + gap); }
                    baseline += step;
                }
            });
        }
        if (c.taxLine) {
            wrap([c.taxLine], width, 7.5, false).forEach(function (text) {
                rows.push({ text: text, size: 7.5, bold: false, dx: 0, baseline: baseline });
                baseline += 10 * PT;
            });
        }
        if (rows.length === 0) {
            add('');
        }

        return rows;
    }

    function textGeometry(el, x, y) {
        var fs = fontSize(el);
        var lh = el.lineHeightPt;
        var bold = !!el.content.bold;
        var baseline = y + el.shiftPt * PT;
        var rows;
        if (el.key === 'info_lines') {
            rows = infoRows(el, baseline);
        } else {
            var lines = wrap(el.content.lines || [], el.width ? parseFloat(el.width) : null, fs, bold);
            rows = lines.map(function (text, i) {
                return { text: text, size: fs, bold: bold, dx: 0, baseline: baseline + i * lh * PT };
            });
        }
        var last = rows[rows.length - 1];
        if (el.content.tail) {
            var tail = el.content.tail;
            var tailLines = wrap(tail.lines, el.width ? parseFloat(el.width) : null, tail.fontSize, false);
            var tailBase = last.baseline + tail.gapPt * PT;
            tailLines.forEach(function (text, i) {
                rows.push({ text: text, size: tail.fontSize, bold: false, dx: 0, baseline: tailBase + i * tail.lineHeightPt * PT });
            });
            last = rows[rows.length - 1];
        }
        var top = Math.min.apply(null, rows.map(function (r) { return r.baseline - ASCENT * r.size * PT; }));
        var bottom = Math.max.apply(null, rows.map(function (r) { return r.baseline + (CONTENT - ASCENT) * r.size * PT; }));
        var natural = Math.max.apply(null, rows.map(function (r) { return r.dx + textWidthMm(r.text, r.size, r.bold); }));

        return {
            x: x, y: y, top: top, h: bottom - top,
            w: el.width ? parseFloat(el.width) : natural,
            rows: rows,
            // lowest point as the generator registers it (HeaderFrames::occupyText)
            occupied: last.baseline + DESCENT * last.size * PT,
            lastBaseline: last.baseline
        };
    }

    // Width / height of an image-like block: the logo, or a square QR code.
    function ratioOf(el) {
        return el.qr ? 1 : logoRatio;
    }

    function logoGeometry(el, x, y) {
        var w = el.width ? parseFloat(el.width) : null;
        if (!w && el.qr) {
            w = el.def.width;
        }
        if (!w) {
            // fitted into 120 x 50 pt like fitBox() of the generators
            var maxW = 120 * PT;
            var maxH = 50 * PT;
            w = Math.min(maxW, maxH * logoRatio);
        }
        var h = w / ratioOf(el);

        return { x: x, y: y, top: y, w: w, h: h, occupied: y + h };
    }

    function defaultX(el) {
        if (el.key === 'logo' && !el.customized && !el.width) {
            var g = logoGeometry(el, 0, 0);
            return config.logoLeftDefault ? margin : PAGE_W - margin - g.w;
        }
        return el.def.x;
    }

    function layout() {
        geometry = {};
        // 1. fixed frames
        elements.forEach(function (el) {
            if (isFlowing(el) || (el.follows && !el.customized)) {
                return;
            }
            var x = el.customized ? el.x : defaultX(el);
            var y = el.customized ? el.y : el.def.y;
            geometry[el.key] = el.anchor === 'top' ? logoGeometry(el, x, y) : textGeometry(el, x, y);
        });
        // 2. blocks that follow another one (sender line above the address)
        elements.forEach(function (el) {
            if (el.follows && !el.customized) {
                var target = geometry[el.follows];
                var tx = target ? target.x : el.def.x;
                var ty = target ? target.y - el.followOffsetPt * PT : el.def.y;
                geometry[el.key] = textGeometry(el, tx, ty);
            }
        });
        // 3. body start below the lowest visible frame (page number does not count)
        var lowest = 0;
        Object.keys(geometry).forEach(function (key) {
            if (key !== 'page_number' && !byKey[key].hidden && !byKey[key].qr) {
                lowest = Math.max(lowest, geometry[key].occupied);
            }
        });
        var cursor;
        if (config.continuation) {
            // *PdfGenerator::drawHeader(): min(lowest, top margin) - 21.5 pt (packing list: 11.5 pt)
            cursor = Math.max(lowest, margin) + (config.documentType === 'packliste' ? 11.5 : 21.5) * PT;
        } else {
            cursor = config.dunning ? lowest + 24 * PT : lowest + 11.5 * PT;
        }
        // intro text: part of the flow unless it has an own position
        var intro = byKey.intro_text;
        if (intro && intro.hidden) {
            geometry.intro_text = textGeometry(intro, intro.customized ? intro.x : margin, intro.customized ? intro.y : cursor + 6 * PT);
        } else if (intro && isFlowing(intro)) {
            var gi = textGeometry(intro, margin, cursor + 6 * PT);
            geometry.intro_text = gi;
            cursor = gi.lastBaseline + intro.lineHeightPt * PT;
        } else if (intro) {
            cursor = Math.max(cursor, geometry.intro_text.lastBaseline + intro.lineHeightPt * PT);
        }
        var body = { lineY: cursor + 6 * PT, tableY: cursor + 26 * PT };
        // sample table (header + 4 rows + totals)
        body.tableBottom = body.tableY + (18 + 4 * 15) * PT;
        body.totalsBottom = body.tableBottom + 4 * 14 * PT;
        // invoice: payment QR code below the totals, before the closing text
        var flowCursor = body.totalsBottom + 20 * PT;
        var paymentQr = byKey.payment_qr;
        if (paymentQr && isFlowing(paymentQr)) {
            geometry.payment_qr = logoGeometry(paymentQr, margin, body.totalsBottom + 16 * PT);
            if (!paymentQr.hidden) {
                flowCursor = geometry.payment_qr.occupied + 22 * PT;
            }
        }
        var closing = byKey.closing_text;
        if (closing && isFlowing(closing)) {
            geometry.closing_text = textGeometry(closing, margin, flowCursor);
            if (!closing.hidden) {
                flowCursor = geometry.closing_text.occupied + 10 * PT;
            }
        }
        // offer: acceptance QR code after the closing text
        var acceptanceQr = byKey.acceptance_qr;
        if (acceptanceQr && isFlowing(acceptanceQr)) {
            geometry.acceptance_qr = logoGeometry(acceptanceQr, margin, flowCursor);
        }
        geometry.__body = body;
    }

    // ---- Rendering ---------------------------------------------------------

    function px(mm) {
        return (mm * pxPerMm) + 'px';
    }

    function div(className, style, parent) {
        var node = document.createElement('div');
        if (className) {
            node.className = className;
        }
        Object.keys(style || {}).forEach(function (k) { node.style[k] = style[k]; });
        (parent || page).appendChild(node);

        return node;
    }

    function render() {
        applyInfoContent();
        layout();
        page.innerHTML = '';
        page.style.width = px(PAGE_W);
        page.style.height = px(PAGE_H);
        var guides = guidesToggle.checked;

        if (guides) {
            // page margins like in a word processor
            var guideStyle = 'absolute pointer-events-none border-dashed border-sky-400/70';
            div(guideStyle + ' border-l', { left: px(margin), top: 0, bottom: 0 });
            div(guideStyle + ' border-l', { left: px(PAGE_W - margin), top: 0, bottom: 0 });
            div(guideStyle + ' border-t', { top: px(margin), left: 0, right: 0 });
            if (config.hasFooter) {
                div(guideStyle + ' border-t', { top: px(FOOTER_TOP_MM - 12 * PT), left: 0, right: 0 });
            }
        }
        if (config.isLetter && !config.continuation) {
            // window of the envelope (DIN 5008) and fold marks
            var zone = div('absolute pointer-events-none border border-dashed border-amber-400/70', {
                left: px(20), top: px(45), width: px(85), height: px(45),
                background: 'repeating-linear-gradient(45deg, rgba(251,191,36,0.10) 0, rgba(251,191,36,0.10) 6px, transparent 6px, transparent 12px)'
            });
            zone.title = <?= json_encode(t('settings.pdf_layout.window_zone_hint')) ?>;
            [105, 210].forEach(function (mm) {
                div('absolute h-px bg-slate-400 pointer-events-none', { left: 0, width: px(5), top: px(mm) });
            });
        }

        renderBody(geometry.__body);

        if (config.hasFooter) {
            var footerZone = document.createElement('a');
            footerZone.href = '#fusszeile';
            footerZone.className = 'absolute left-0 right-0 bottom-0 block border-t border-slate-400 hover:bg-sky-50/60';
            footerZone.style.top = px(FOOTER_TOP_MM);
            footerZone.title = <?= json_encode(t('settings.pdf_layout.footer.zone_hint')) ?>;
            var preview = div('absolute inset-x-0 top-0 flex', { padding: '0 ' + px(40 * PT) }, footerZone);
            preview.setAttribute('data-footer-preview', '');
            page.appendChild(footerZone);
        }

        elements.forEach(renderFrame);

        snapLines.forEach(function (line) {
            if (line.axis === 'x') {
                div('absolute top-0 bottom-0 w-px bg-pink-500 pointer-events-none', { left: px(line.mm) });
            } else {
                div('absolute left-0 right-0 h-px bg-pink-500 pointer-events-none', { top: px(line.mm) });
            }
        });

        if (typeof renderFooterPreview === 'function') {
            renderFooterPreview();
        }
        renderPanel();
        renderList();
    }

    function renderBody(body) {
        var left = margin;
        var width = PAGE_W - 2 * margin;
        var muted = 'absolute pointer-events-none';
        div(muted, { left: px(left), width: px(width), top: px(body.lineY), height: Math.max(1, 1 * PT * pxPerMm) + 'px', background: config.accent });
        var label = div(muted + ' text-[10px] font-medium text-sky-600', { left: px(left), top: px(body.lineY - 4) });
        label.textContent = config.labels.body;
        div(muted + ' bg-slate-100', { left: px(left), width: px(width), top: px(body.tableY), height: px(18 * PT) });
        for (var i = 0; i < 4; i++) {
            var rowTop = body.tableY + (18 + i * 15 + 6) * PT;
            div(muted + ' bg-slate-200', { left: px(left + 2), width: px(width * 0.45), top: px(rowTop), height: px(3.5 * PT) });
            div(muted + ' bg-slate-200', { left: px(left + width - 30), width: px(28), top: px(rowTop), height: px(3.5 * PT) });
        }
        for (var j = 0; j < 3; j++) {
            div(muted + ' bg-slate-200', { left: px(left + width - 70), width: px(68), top: px(body.tableBottom + (j * 14 + 8) * PT), height: px(3.5 * PT) });
        }
    }

    function renderFrame(el) {
        var g = geometry[el.key];
        if (!g) {
            return;
        }
        var selected = el.key === selectedKey;
        var frame = div('absolute cursor-move', {
            left: px(g.x), top: px(g.top), width: px(Math.max(g.w, 3)), height: px(Math.max(g.h, 2))
        });
        frame.dataset.key = el.key;
        frame.title = el.label;
        frame.style.outline = selected ? '2px solid #0ea5e9' : (el.customized ? '1px solid rgba(14,165,233,0.55)' : '1px dashed rgba(100,116,139,0.45)');
        frame.style.outlineOffset = '1px';
        if (el.hidden) {
            frame.style.opacity = '0.3';
            frame.title = el.label + ' – ' + config.labels.hidden;
        }
        if (el.qr) {
            renderQrSample(frame, el, g);
        } else if (el.anchor === 'top') {
            if (config.logoUrl) {
                var img = document.createElement('img');
                img.src = config.logoUrl;
                img.draggable = false;
                img.className = 'h-full w-full object-contain pointer-events-none';
                frame.appendChild(img);
            } else {
                frame.className += ' flex items-center justify-center bg-slate-100 text-xs text-slate-400';
                frame.textContent = 'Logo';
            }
        } else {
            g.rows.forEach(function (row) {
                var line = div('absolute whitespace-nowrap pointer-events-none', {
                    left: px(row.dx || 0),
                    top: px(row.baseline - ASCENT * row.size * PT - g.top),
                    fontSize: px(row.size * PT),
                    lineHeight: px(CONTENT * row.size * PT),
                    fontWeight: row.bold ? '700' : '400',
                    color: el.content.accent && row.bold ? config.accent : '#111',
                    textDecoration: el.content.underline ? 'underline' : 'none'
                }, frame);
                line.textContent = row.text;
            });
        }
        if (selected) {
            handlesFor(el).forEach(function (handle) {
                var h = div('absolute h-2.5 w-2.5 rounded-sm border border-sky-600 bg-white', {
                    cursor: handle.cursor,
                    left: handle.left, top: handle.top, transform: 'translate(-50%, -50%)'
                }, frame);
                h.dataset.handle = handle.name;
            });
        }
    }

    // Stylised QR code (finder patterns + pseudo-random modules) and the
    // caption next to it, like App\Infrastructure\Pdf\QrCodePdfBlock.
    function renderQrSample(frame, el, g) {
        var n = 25;
        var quiet = 2;
        var module = g.w / (n + 2 * quiet);
        var svgNs = 'http://www.w3.org/2000/svg';
        var svg = document.createElementNS(svgNs, 'svg');
        svg.setAttribute('viewBox', '0 0 ' + (n + 2 * quiet) + ' ' + (n + 2 * quiet));
        svg.setAttribute('class', 'absolute inset-0 h-full w-full pointer-events-none');
        svg.style.background = '#fff';
        function rect(x, y, w, h, fill) {
            var r = document.createElementNS(svgNs, 'rect');
            r.setAttribute('x', x + quiet);
            r.setAttribute('y', y + quiet);
            r.setAttribute('width', w);
            r.setAttribute('height', h);
            r.setAttribute('fill', fill);
            svg.appendChild(r);
        }
        function finder(x, y) {
            rect(x, y, 7, 7, '#111');
            rect(x + 1, y + 1, 5, 5, '#fff');
            rect(x + 2, y + 2, 3, 3, '#111');
        }
        var seed = 7;
        for (var row = 0; row < n; row++) {
            for (var col = 0; col < n; col++) {
                var inFinder = (row < 8 && col < 8) || (row < 8 && col >= n - 8) || (row >= n - 8 && col < 8);
                seed = (seed * 1103515245 + 12345) & 0x7fffffff;
                if (!inFinder && (seed >> 16) % 2 === 0) {
                    rect(col, row, 1, 1, '#111');
                }
            }
        }
        finder(0, 0);
        finder(n - 7, 0);
        finder(0, n - 7);
        frame.appendChild(svg);

        // caption: right of the code, left of it when there is no room
        var gap = 14 * PT;
        var rightRoom = PAGE_W - margin - (g.x + g.w + gap);
        var leftRoom = g.x - gap - margin;
        var minText = 150 * PT;
        var caption = div('absolute pointer-events-none whitespace-nowrap', {}, frame);
        var captionWidth;
        if (rightRoom >= minText) {
            caption.style.left = px(g.w + gap);
            caption.style.top = px(18 * PT - ASCENT * 11 * PT);
            captionWidth = rightRoom;
        } else if (leftRoom >= minText) {
            captionWidth = Math.min(leftRoom, 220 * PT);
            caption.style.left = px(-gap - captionWidth);
            caption.style.top = px(18 * PT - ASCENT * 11 * PT);
        } else {
            captionWidth = Math.max(110 * PT, PAGE_W - margin - g.x);
            caption.style.left = '0px';
            caption.style.top = px(g.w + 12 * PT - ASCENT * 11 * PT);
        }
        caption.style.width = px(captionWidth);
        caption.style.overflow = 'hidden';
        (el.content.lines || []).forEach(function (text, i) {
            var size = i === 0 ? 11 : 8.5;
            var line = div('', {
                fontSize: px(size * PT),
                lineHeight: px((i === 0 ? 16 : 11) * PT),
                fontWeight: i === 0 ? '700' : '400',
                color: '#111',
                opacity: '0.75'
            }, caption);
            line.textContent = text;
        });
    }

    function handlesFor(el) {
        if (el.resize === 'proportional') {
            return [
                { name: 'nw', left: '0%', top: '0%', cursor: 'nwse-resize' },
                { name: 'ne', left: '100%', top: '0%', cursor: 'nesw-resize' },
                { name: 'sw', left: '0%', top: '100%', cursor: 'nesw-resize' },
                { name: 'se', left: '100%', top: '100%', cursor: 'nwse-resize' }
            ];
        }
        if (el.resize === 'width') {
            return [
                { name: 'w', left: '0%', top: '50%', cursor: 'ew-resize' },
                { name: 'e', left: '100%', top: '50%', cursor: 'ew-resize' }
            ];
        }

        return [];
    }

    // ---- Model changes -----------------------------------------------------

    // Turns an automatic block into one with an own position at the place
    // where it is currently shown.
    function materialize(el) {
        if (el.customized) {
            return;
        }
        var g = geometry[el.key];
        el.x = round(g.x);
        el.y = round(g.y);
        if (el.anchor === 'top' && !el.width) {
            el.width = null;
        }
        el.customized = true;
    }

    function round(mm) {
        return Math.round(mm * 10) / 10;
    }

    function changed() {
        dirty = true;
        render();
    }

    function select(key) {
        selectedKey = key;
        render();
    }

    function resetElement(el) {
        el.customized = false;
        el.x = el.def.x;
        el.y = el.def.y;
        el.width = el.def.width;
        el.fontSize = el.def.fontSize;
        el.hidden = el.def.hidden;
        changed();
    }

    // Snapping of the frame edges to margins and page centre.
    function snap(el, x, w) {
        snapLines = [];
        if (!snapToggle.checked) {
            return x;
        }
        var candidates = [
            { edge: x, target: margin, offset: 0 },
            { edge: x + w, target: PAGE_W - margin, offset: -w },
            { edge: x + w / 2, target: PAGE_W / 2, offset: -w / 2 },
            { edge: x, target: 20, offset: 0 } // window of the envelope
        ];
        for (var i = 0; i < candidates.length; i++) {
            if (Math.abs(candidates[i].edge - candidates[i].target) <= SNAP_MM) {
                snapLines = [{ axis: 'x', mm: candidates[i].target }];
                return candidates[i].target + candidates[i].offset;
            }
        }

        return x;
    }

    // ---- Mouse: move and resize -------------------------------------------

    var drag = null;

    page.addEventListener('mousedown', function (event) {
        var handle = event.target.closest('[data-handle]');
        var frame = event.target.closest('[data-key]');
        if (!frame) {
            if (selectedKey !== null) {
                select(null);
            }
            return;
        }
        var el = byKey[frame.dataset.key];
        if (selectedKey !== el.key) {
            selectedKey = el.key;
        }
        var g = geometry[el.key];
        drag = {
            el: el,
            handle: handle ? handle.dataset.handle : null,
            startX: event.clientX,
            startY: event.clientY,
            g: { x: g.x, y: g.y, w: g.w, h: g.h },
            moved: false
        };
        page.focus();
        event.preventDefault();
        render();
    });

    document.addEventListener('mousemove', function (event) {
        if (!drag) {
            return;
        }
        var dx = (event.clientX - drag.startX) / pxPerMm;
        var dy = (event.clientY - drag.startY) / pxPerMm;
        if (!drag.moved && Math.abs(dx) + Math.abs(dy) < 0.8) {
            return;
        }
        if (!drag.moved) {
            materialize(drag.el);
            drag.moved = true;
        }
        var el = drag.el;
        var g = drag.g;
        if (!drag.handle) {
            el.x = round(snap(el, g.x + dx, g.w));
            el.y = round(Math.max(0, Math.min(PAGE_H - 5, g.y + dy)));
        } else if (el.resize === 'width') {
            if (drag.handle === 'e') {
                el.width = round(Math.max(10, Math.min(PAGE_W - g.x, g.w + dx)));
            } else {
                var newW = Math.max(10, g.w - dx);
                el.x = round(g.x + g.w - newW);
                el.width = round(newW);
            }
        } else if (el.resize === 'proportional') {
            var grow = drag.handle.indexOf('e') !== -1 ? dx : -dx;
            var w = Math.max(el.qr ? 15 : 8, Math.min(PAGE_W, g.w + grow));
            var h = w / ratioOf(el);
            el.width = round(w);
            el.x = round(drag.handle.indexOf('w') !== -1 ? g.x + g.w - w : g.x);
            el.y = round(drag.handle.indexOf('n') !== -1 ? g.y + g.h - h : g.y);
        }
        dirty = true;
        render();
    });

    document.addEventListener('mouseup', function () {
        if (drag) {
            drag = null;
            snapLines = [];
            render();
        }
    });

    // Keyboard: arrows move the selected block (Shift = 5 mm), Esc deselects.
    // On the document so nudging keeps working after a toolbar or panel
    // button was clicked; typing in form fields is left alone.
    document.addEventListener('keydown', function (event) {
        var el = selectedKey ? byKey[selectedKey] : null;
        var target = event.target;
        if (!el || (target && /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName)) || (target && target.isContentEditable)) {
            return;
        }
        var step = event.shiftKey ? 5 : 0.5;
        var moves = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };
        if (moves[event.key]) {
            materialize(el);
            el.x = round(el.x + moves[event.key][0]);
            el.y = round(el.y + moves[event.key][1]);
            event.preventDefault();
            changed();
        } else if (event.key === 'Escape') {
            select(null);
        }
    });

    // ---- Formatting panel --------------------------------------------------

    var form = panel.querySelector('[data-form]');
    var empty = panel.querySelector('[data-empty]');

    function statusBadge(node, el) {
        node.textContent = el.hidden ? config.labels.hidden : (el.customized ? config.labels.custom : config.labels.auto);
        node.className = (node.className.replace(/ ?(bg|text|dark:bg|dark:text)-[^ ]+/g, '')) + (el.hidden
            ? ' bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300'
            : (el.customized
                ? ' bg-sky-100 text-sky-700 dark:bg-sky-500/20 dark:text-sky-300'
                : ' bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400'));
    }

    function renderPanel() {
        var el = selectedKey ? byKey[selectedKey] : null;
        form.classList.toggle('hidden', !el);
        empty.classList.toggle('hidden', !!el);
        if (!el) {
            return;
        }
        var g = geometry[el.key];
        form.querySelector('[data-label]').textContent = el.label;
        statusBadge(form.querySelector('[data-status]'), el);
        form.querySelector('[data-field="hidden"]').checked = !!el.hidden;
        setValue('x', round(g.x));
        setValue('y', round(g.y));
        var widthRow = form.querySelector('[data-width-row]');
        widthRow.classList.toggle('hidden', el.resize === 'none');
        setValue('width', round(g.w));
        form.querySelector('[data-auto-width-row]').classList.toggle('hidden', el.resize !== 'width' && el.resize !== 'proportional');
        form.querySelector('[data-field="autoWidth"]').checked = !el.width;
        form.querySelector('[data-field="width"]').disabled = !el.width && el.resize === 'width';
        form.querySelector('[data-font-row]').classList.toggle('hidden', !el.supportsFontSize);
        setValue('fontSize', fontSize(el));
        form.querySelector('[data-flow-hint]').classList.toggle('hidden', !isFlowing(el) || !!el.qr);
        form.querySelector('[data-qr-hint]').classList.toggle('hidden', !el.qr);
    }

    function setValue(field, value) {
        var input = form.querySelector('[data-field="' + field + '"]');
        if (document.activeElement !== input) {
            input.value = value;
        }
    }

    form.querySelectorAll('input[type=number]').forEach(function (input) {
        input.addEventListener('change', function () {
            var el = byKey[selectedKey];
            var value = parseFloat(input.value.replace(',', '.'));
            if (!el || isNaN(value)) {
                return;
            }
            materialize(el);
            var field = input.dataset.field;
            if (field === 'fontSize') {
                el.fontSize = Math.max(4, Math.min(72, value));
            } else if (field === 'width') {
                el.width = Math.max(el.qr ? 15 : 8, Math.min(PAGE_W, value));
            } else {
                el[field] = value;
            }
            changed();
        });
    });
    form.querySelector('[data-field="hidden"]').addEventListener('change', function (event) {
        byKey[selectedKey].hidden = event.target.checked;
        changed();
    });
    form.querySelector('[data-field="autoWidth"]').addEventListener('change', function (event) {
        var el = byKey[selectedKey];
        materialize(el);
        el.width = event.target.checked ? null : round(geometry[el.key].w);
        changed();
    });
    form.querySelectorAll('[data-font-step]').forEach(function (button) {
        button.addEventListener('click', function () {
            var el = byKey[selectedKey];
            materialize(el);
            el.fontSize = Math.max(4, Math.min(72, fontSize(el) + parseFloat(button.dataset.fontStep)));
            changed();
        });
    });
    form.querySelectorAll('[data-align]').forEach(function (button) {
        button.addEventListener('click', function () {
            var el = byKey[selectedKey];
            var g = geometry[el.key];
            materialize(el);
            var align = button.dataset.align;
            el.x = round(align === 'left' ? margin : (align === 'right' ? PAGE_W - margin - g.w : (PAGE_W - g.w) / 2));
            changed();
        });
    });
    form.querySelector('[data-reset]').addEventListener('click', function () {
        resetElement(byKey[selectedKey]);
    });

    function renderList() {
        list.innerHTML = '';
        elements.forEach(function (el) {
            var item = document.createElement('li');
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'flex w-full items-center justify-between gap-2 rounded px-2 py-1 text-left text-xs hover:bg-slate-100 dark:hover:bg-slate-800' + (el.key === selectedKey ? ' bg-sky-50 dark:bg-sky-500/10' : '');
            var name = document.createElement('span');
            name.textContent = el.label;
            name.className = 'text-slate-700 dark:text-slate-300';
            var status = document.createElement('span');
            status.className = 'rounded px-1.5 py-0.5 text-[10px] font-medium';
            statusBadge(status, el);
            button.appendChild(name);
            button.appendChild(status);
            button.addEventListener('click', function () { select(el.key); page.focus(); });
            item.appendChild(button);
            list.appendChild(item);
        });
    }

    // ---- Zoom, guides, logo -------------------------------------------------

    function applyZoom() {
        var value = zoomSelect.value;
        if (value === 'fit') {
            pxPerMm = Math.max(1.5, (viewport.clientWidth - 48) / PAGE_W);
        } else {
            pxPerMm = 3.7795 * parseFloat(value); // 96 dpi
        }
        render();
    }
    zoomSelect.addEventListener('change', applyZoom);
    guidesToggle.addEventListener('change', render);
    window.addEventListener('resize', function () {
        if (zoomSelect.value === 'fit') {
            applyZoom();
        }
    });

    config.logoLeftDefault = <?= json_encode($sample['logoLeft']) ?>;
    if (config.logoUrl) {
        var probe = new Image();
        probe.onload = function () {
            if (probe.naturalWidth > 0 && probe.naturalHeight > 0) {
                logoRatio = probe.naturalWidth / probe.naturalHeight;
                render();
            }
        };
        probe.src = config.logoUrl;
    }

    // ---- Info block: content and presentation (InfoBlockSettings) --------

    var infoCard = document.getElementById('infoblock');
    var infoText = document.getElementById('info-lines');
    var infoHeading = document.getElementById('info-heading');
    var infoNumber = document.getElementById('info-number-in-title');

    function infoState() {
        if (!infoCard) {
            return { custom: false, table: false, heading: '', numberInTitle: false };
        }

        return {
            custom: infoCard.querySelector('input[name="info_mode"]:checked').value === 'custom',
            table: infoCard.querySelector('input[name="info_style"]:checked').value === 'table',
            heading: infoHeading.value.trim(),
            numberInTitle: !!(infoNumber && infoNumber.checked)
        };
    }

    // Mirrors InfoBlockSettings::resolve(): a line whose placeholders are all empty is dropped.
    function resolveInfoLines(text) {
        var known = config.info.placeholders;
        var lines = [];
        text.split(/\r?\n/).forEach(function (raw) {
            var placeholders = 0;
            var filled = 0;
            var line = raw.replace(/\{([a-z_]+)\}/g, function (match, name) {
                if (known.indexOf(name) < 0) {
                    return match;
                }
                placeholders++;
                var value = String(config.info.values[name] || '').trim();
                if (value !== '') {
                    filled++;
                }
                return value;
            });
            if (placeholders > 0 && filled === 0) {
                return;
            }
            line = line.replace(/[ \t]+/g, ' ').trim();
            if (line !== '') {
                lines.push(line);
            }
        });

        return lines;
    }

    function applyInfoContent() {
        var state = infoState();
        var number = config.info.values.nummer || '';
        if (byKey.title) {
            byKey.title.content.lines = [state.numberInTitle && number ? config.info.title + ' ' + number : config.info.title];
        }
        var info = byKey.info_lines;
        if (!info) {
            return;
        }
        var lines;
        if (state.custom) {
            lines = resolveInfoLines(infoText.value);
        } else {
            lines = config.info.autoLines.slice(state.numberInTitle && config.info.autoStartsWithNumber ? 1 : 0);
        }
        info.content = {
            lines: lines,
            heading: state.heading,
            table: state.table,
            taxLine: state.custom ? '' : config.info.taxLine
        };
    }

    if (infoCard) {
        var customBox = infoCard.querySelector('[data-info-custom]');
        var lastCaret = null;
        function infoChanged() {
            customBox.classList.toggle('hidden', !infoState().custom);
            dirty = true;
            render();
        }
        infoCard.addEventListener('input', infoChanged);
        infoCard.addEventListener('change', infoChanged);
        infoText.addEventListener('blur', function () {
            lastCaret = [infoText.selectionStart, infoText.selectionEnd];
        });
        infoCard.querySelectorAll('[data-info-placeholder]').forEach(function (button) {
            button.addEventListener('click', function () {
                var token = '{' + button.getAttribute('data-info-placeholder') + '}';
                var range = lastCaret || [infoText.value.length, infoText.value.length];
                infoText.value = infoText.value.slice(0, range[0]) + token + infoText.value.slice(range[1]);
                infoText.focus();
                infoText.selectionStart = infoText.selectionEnd = range[0] + token.length;
                lastCaret = null;
                infoChanged();
            });
        });
        document.getElementById('info-load-default').addEventListener('click', function (event) {
            function load() {
                infoText.value = config.info.defaultLines.join('\n');
                infoChanged();
            }
            if (infoText.value.trim() === '') {
                load();
                return;
            }
            window.confirmGate('settings.pdf_layout.info.load_default', event, <?= json_encode(t('settings.pdf_layout.info.load_default_confirm')) ?>, 'danger')
                .then(function (ok) { if (ok) { load(); } });
        });
    }

    function showInfoErrors(errors) {
        if (!infoCard) {
            return;
        }
        infoCard.querySelectorAll('[data-info-error]').forEach(function (node) {
            var message = errors[node.getAttribute('data-info-error')];
            node.textContent = message || '';
            node.classList.toggle('hidden', !message);
        });
    }

    // ---- Transfer the layout to / from other document types ---------------

    var copyToggle = document.getElementById('pdf-layout-copy-toggle');
    var copyPanel = document.getElementById('pdf-layout-copy');
    copyToggle.addEventListener('click', function () {
        var open = copyPanel.classList.toggle('hidden') === false;
        copyToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    copyPanel.querySelectorAll('[data-copy-form]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (form.querySelectorAll('input[name="targets[]"]').length > 1 && !form.querySelector('input[name="targets[]"]:checked')) {
                return;
            }
            var submit = form.querySelector('button[type="submit"]');
            window.confirmGate('settings.pdf_layout.copy', event, form.getAttribute('data-copy-form'), 'danger', { okLabel: submit ? submit.textContent.trim() : '' })
                .then(function (ok) {
                    if (!ok) {
                        return;
                    }
                    dirty = false; // the confirmation already mentions unsaved changes
                    form.submit();
                });
        });
    });

    // ---- Saving ------------------------------------------------------------

    function showFlash(message, isError) {
        var flash = document.getElementById('pdf-layout-flash');
        flash.textContent = message;
        flash.className = 'rounded-md px-3 py-1 text-xs ' + (isError
            ? 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-300'
            : 'bg-green-50 text-green-700 dark:bg-green-900/30 dark:text-green-300');
    }

    function save(onlyReset) {
        var body = new URLSearchParams();
        if (!onlyReset) {
            elements.forEach(function (el) {
                if (el.hidden !== el.def.hidden) {
                    body.append('positions[' + el.key + '][hidden]', el.hidden ? '1' : '0');
                }
                if (!el.customized) {
                    return;
                }
                body.append('positions[' + el.key + '][x]', el.x);
                body.append('positions[' + el.key + '][y]', el.y);
                if (el.width) {
                    body.append('positions[' + el.key + '][width]', el.width);
                }
                if (el.supportsFontSize && el.fontSize) {
                    body.append('positions[' + el.key + '][fontSize]', el.fontSize);
                }
            });
        }

        if (infoCard) {
            var state = infoState();
            body.append('infoBlock[custom]', state.custom ? '1' : '0');
            body.append('infoBlock[lines]', infoText.value);
            body.append('infoBlock[style]', state.table ? 'table' : 'lines');
            body.append('infoBlock[heading]', state.heading);
            body.append('infoBlock[numberInTitle]', state.numberInTitle ? '1' : '0');
        }

        return fetch(saveUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': window.CSRF_TOKEN
            },
            body: body.toString()
        });
    }

    document.getElementById('pdf-layout-save').addEventListener('click', function () {
        save(false).then(function (response) {
            if (response.ok) {
                dirty = false;
                showInfoErrors({});
                showFlash(config.labels.saved, false);
            } else if (response.status === 422) {
                return response.json().then(function (data) {
                    showInfoErrors(data.errors || {});
                    showFlash(config.labels.invalid, true);
                });
            } else {
                showFlash(config.labels.error, true);
            }
        }).catch(function () {
            showFlash(config.labels.error, true);
        });
    });

    document.getElementById('pdf-layout-reset-all').addEventListener('click', function () {
        elements.forEach(function (el) {
            el.customized = false;
            el.x = el.def.x;
            el.y = el.def.y;
            el.width = el.def.width;
            el.fontSize = el.def.fontSize;
            el.hidden = el.def.hidden;
        });
        dirty = true;
        render();
    });

    window.addEventListener('beforeunload', function (event) {
        if (dirty) {
            event.preventDefault();
            event.returnValue = config.labels.unsaved;
        }
    });

    // --- Document footer: live preview, mirrors App\Infrastructure\Pdf\DocumentFooter ---
    var footerValues = <?= json_encode($footerValues, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    var footerDefaults = <?= json_encode(DocumentFooterSettings::DEFAULT_COLUMNS, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    var maxLines = <?= DocumentFooterSettings::MAX_LINES ?>;
    var footerForm = document.getElementById('fusszeile');
    var columnInputs = Array.prototype.slice.call(footerForm.querySelectorAll('[data-footer-column]'));
    var lastFocused = columnInputs[0];

    function footerTemplates() {
        var custom = footerForm.querySelector('input[name="footer_mode"]:checked').value === 'custom';

        return custom ? columnInputs.map(function (input) { return input.value; }) : footerDefaults;
    }

    function resolveColumns(templates) {
        var columns = [];
        templates.forEach(function (template) {
            var lines = [];
            var hadPlaceholder = false;
            var hadValue = false;
            template.split(/\r?\n/).forEach(function (rawLine) {
                var placeholders = 0;
                var filled = 0;
                var line = rawLine.replace(/\{([a-z_]+)\}/g, function (match, name) {
                    if (!Object.prototype.hasOwnProperty.call(footerValues, name)) {
                        return match;
                    }
                    placeholders++;
                    var value = (footerValues[name] || '').trim();
                    if (value !== '') {
                        filled++;
                    }

                    return value;
                });
                hadPlaceholder = hadPlaceholder || placeholders > 0;
                hadValue = hadValue || filled > 0;
                if (placeholders > 0 && filled === 0) {
                    return;
                }
                line = line.replace(/[ \t]+/g, ' ').trim();
                if (line !== '') {
                    lines.push(line);
                }
            });
            if (lines.length > 0 && !(hadPlaceholder && !hadValue)) {
                columns.push(lines.slice(0, maxLines));
            }
        });

        return columns;
    }

    var footerMeasure = document.createElement('canvas').getContext('2d');

    function columnWidths(natural, available) {
        var count = natural.length;
        var equal = available / count;
        if (Math.max.apply(null, natural) <= equal) {
            return natural.map(function () { return equal; });
        }
        var total = natural.reduce(function (a, b) { return a + b; }, 0);
        if (total <= available) {
            var extra = (available - total) / count;

            return natural.map(function (w) { return w + extra; });
        }

        return natural.map(function (w) { return w * available / total; });
    }

    function renderFooterPreview() {
        var preview = document.querySelector('[data-footer-preview]');
        if (!preview) {
            return;
        }
        var columns = resolveColumns(footerTemplates());
        preview.innerHTML = '';
        if (columns.length === 0) {
            return;
        }
        var ptToPx = 25.4 / 72 * pxPerMm;
        var availablePt = PAGE_W / 25.4 * 72 - 80; // page width minus 2 x 40 pt margin
        var natural = columns.map(function (lines) {
            footerMeasure.font = '7.5px Helvetica, Arial, sans-serif';
            return Math.max.apply(null, lines.map(function (line) { return footerMeasure.measureText(line).width; })) + 8;
        });
        var widths = columnWidths(natural, availablePt);
        columns.forEach(function (lines, index) {
            var column = document.createElement('div');
            column.style.width = (widths[index] * ptToPx) + 'px';
            column.style.padding = '0 ' + (4 * ptToPx) + 'px';
            column.style.paddingTop = (6 * ptToPx) + 'px';
            column.style.fontSize = (7.5 * ptToPx) + 'px';
            column.style.lineHeight = (10 * ptToPx) + 'px';
            column.className = 'overflow-hidden whitespace-nowrap text-slate-600';
            lines.forEach(function (line) {
                var row = document.createElement('div');
                row.className = 'overflow-hidden text-ellipsis';
                row.textContent = line;
                column.appendChild(row);
            });
            preview.appendChild(column);
        });
    }

    function syncFooterMode() {
        var custom = footerForm.querySelector('input[name="footer_mode"]:checked').value === 'custom';
        columnInputs.forEach(function (input) {
            input.readOnly = !custom;
            input.classList.toggle('opacity-60', !custom);
        });
        renderFooterPreview();
    }

    footerForm.querySelectorAll('input[name="footer_mode"]').forEach(function (radio) {
        radio.addEventListener('change', syncFooterMode);
    });
    columnInputs.forEach(function (input) {
        input.addEventListener('input', renderFooterPreview);
        input.addEventListener('focus', function () { lastFocused = input; });
    });
    document.getElementById('footer-load-default').addEventListener('click', function () {
        footerForm.querySelector('input[name="footer_mode"][value="custom"]').checked = true;
        columnInputs.forEach(function (input, index) {
            input.value = footerDefaults[index] || '';
        });
        syncFooterMode();
    });
    footerForm.querySelectorAll('[data-insert-placeholder]').forEach(function (button) {
        button.addEventListener('click', function () {
            var text = '{' + button.dataset.insertPlaceholder + '}';
            var input = lastFocused;
            if (input.readOnly) {
                footerForm.querySelector('input[name="footer_mode"][value="custom"]').checked = true;
                syncFooterMode();
            }
            var start = input.selectionStart || input.value.length;
            var end = input.selectionEnd || start;
            input.value = input.value.slice(0, start) + text + input.value.slice(end);
            input.focus();
            input.setSelectionRange(start + text.length, start + text.length);
            renderFooterPreview();
        });
    });
    syncFooterMode();

    applyZoom();
})();
</script>
