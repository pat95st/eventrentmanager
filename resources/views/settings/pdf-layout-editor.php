<?php
/**
 * Visueller PDF-Vorlagen-Editor (siehe PdfLayoutSettingsController,
 * App\Domain\Settings\PdfLayout\PdfLayoutBlueprint). Zeigt eine
 * maßstäblich verkleinerte A4-Seite (1mm = 2.4px) mit einer frei
 * verschiebbaren Box je Block dieses Dokumenttyps. Gespeichert wird per
 * fetch() als ein Formular-kodierter Block "positions[<key>][x]=…"
 * (identisches Encoding wie ein normales <form>, siehe
 * resources/views/customers/_quick_create_modal.php für das etablierte
 * Muster AJAX+CSRF-Header in diesem Projekt), nicht als JSON — Request
 * kennt bislang keinen JSON-Body-Parser, siehe dortiger Klassendoc.
 *
 * @var \App\Domain\Settings\PdfLayout\PdfDocumentType $documentType
 * @var array<string, \App\Domain\Settings\PdfLayout\PdfLayoutElementDefinition> $elements
 * @var \App\Domain\Settings\PdfLayout\PdfLayoutSettings $settings
 * @var bool $footerCustom
 * @var list<string> $footerColumns
 * @var array<string, string> $footerErrors
 * @var array<string, string|null> $footerValues
 */

use App\Domain\Settings\DocumentFooterSettings;
use App\Domain\Settings\PdfLayout\PdfDocumentType;

use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\t;

// 1mm = 2.4px -> A4 (210 x 297mm) wird als ca. 504 x 713px große Seite
// dargestellt, groß genug zum präzisen Ziehen, aber noch ohne Scrollen
// in der Breite auf einem normalen Laptop-Bildschirm sichtbar.
$pxPerMm = 2.4;
$pageWidthMm = 210.0;
$pageHeightMm = 297.0;

// Fensterumschlag/Falzmarken (DIN 5008) zeichnen aktuell nur Rechnung,
// Angebot und Auftragsbestätigung tatsächlich (siehe *PdfGenerator) — die
// Mahnung hat zwar auch eine Kundenadresse, aber (bewusst, siehe
// DunningPdfGenerator-Klassendoc) kein Fensterkuvert-Layout. Die
// Orientierungshilfe im Editor soll das nicht vorspiegeln.
$hasWindowZone = in_array($documentType, [PdfDocumentType::Invoice, PdfDocumentType::Offer, PdfDocumentType::OrderConfirmation], true);

// The document footer (App\Infrastructure\Pdf\DocumentFooter) is printed on
// offers, order confirmations, invoices (and corrections) and dunning notices.
$hasFooter = in_array($documentType, [PdfDocumentType::Invoice, PdfDocumentType::Offer, PdfDocumentType::OrderConfirmation, PdfDocumentType::Dunning], true);
// DocumentFooter::TOP_Y (78 pt) in mm from the bottom of the page.
$footerTopMm = $pageHeightMm - 78.0 * 25.4 / 72;

$boxes = [];
foreach ($elements as $key => $definition) {
    $position = $settings->get($key);
    $boxes[$key] = [
        'label' => $definition->label,
        'xMm' => $position?->xMm ?? $definition->defaultXMm,
        'yMm' => $position?->yMm ?? $definition->defaultYMm,
        'widthMm' => $position?->widthMm ?? $definition->defaultWidthMm,
        'fontSize' => $position?->fontSize ?? $definition->defaultFontSize,
        'supportsFontSize' => $definition->supportsFontSize,
        'customized' => $position !== null,
        'defaultXMm' => $definition->defaultXMm,
        'defaultYMm' => $definition->defaultYMm,
        'defaultWidthMm' => $definition->defaultWidthMm,
        'defaultFontSize' => $definition->defaultFontSize,
    ];
}
?>
<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100"><?= e(t('settings.pdf_layout.title')) ?></h1>
        <p class="max-w-2xl text-sm text-slate-500 dark:text-slate-400"><?= e(t('settings.pdf_layout.subtitle')) ?></p>
    </div>
    <div class="flex flex-wrap gap-1 rounded-md border border-slate-200 bg-white p-1 dark:border-slate-800 dark:bg-slate-900">
        <?php foreach (PdfDocumentType::cases() as $case): ?>
            <a
                href="/einstellungen/pdf-layout?typ=<?= e($case->value) ?>"
                class="rounded px-3 py-1.5 text-sm font-medium transition-colors <?= $case === $documentType
                    ? 'bg-brand-600 text-white'
                    : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' ?>"
            ><?= e($case->label()) ?></a>
        <?php endforeach; ?>
    </div>
</div>

<div id="pdf-layout-flash" class="mb-4 hidden rounded-md px-4 py-2 text-sm"></div>

<div class="flex flex-wrap items-start gap-6">
    <div
        id="pdf-layout-page"
        class="relative shrink-0 border border-slate-300 bg-white shadow-sm dark:border-slate-700"
        style="width: <?= $pageWidthMm * $pxPerMm ?>px; height: <?= $pageHeightMm * $pxPerMm ?>px;"
        data-px-per-mm="<?= $pxPerMm ?>"
        data-page-width-mm="<?= $pageWidthMm ?>"
        data-page-height-mm="<?= $pageHeightMm ?>"
    >
        <?php if ($hasWindowZone): ?>
            <!-- Sichtfenster des Fensterumschlags (DIN 5008), nur Orientierungshilfe, wird nie mitgespeichert. -->
            <div
                class="pointer-events-none absolute border border-dashed border-amber-400/70 bg-[repeating-linear-gradient(45deg,rgba(251,191,36,0.12)_0,rgba(251,191,36,0.12)_6px,transparent_6px,transparent_12px)]"
                style="left: <?= 20.0 * $pxPerMm ?>px; top: <?= 45.0 * $pxPerMm ?>px; width: <?= 85.0 * $pxPerMm ?>px; height: <?= (90.0 - 45.0) * $pxPerMm ?>px;"
                title="<?= e(t('settings.pdf_layout.window_zone_hint')) ?>"
            ></div>
            <!-- Falzmarken (DIN 5008), am linken Seitenrand. -->
            <div class="pointer-events-none absolute left-0 h-px w-3 bg-slate-400" style="top: <?= 105.0 * $pxPerMm ?>px;"></div>
            <div class="pointer-events-none absolute left-0 h-px w-3 bg-slate-400" style="top: <?= 210.0 * $pxPerMm ?>px;"></div>
        <?php endif; ?>

        <?php foreach ($boxes as $key => $box): ?>
            <div
                data-pdf-layout-box
                data-key="<?= e($key) ?>"
                data-customized="<?= $box['customized'] ? '1' : '0' ?>"
                data-font-size="<?= $box['fontSize'] !== null ? e((string) $box['fontSize']) : '' ?>"
                data-width-mm="<?= $box['widthMm'] !== null ? e((string) $box['widthMm']) : '' ?>"
                data-default-x-mm="<?= e((string) $box['defaultXMm']) ?>"
                data-default-y-mm="<?= e((string) $box['defaultYMm']) ?>"
                data-default-width-mm="<?= $box['defaultWidthMm'] !== null ? e((string) $box['defaultWidthMm']) : '' ?>"
                data-default-font-size="<?= $box['defaultFontSize'] !== null ? e((string) $box['defaultFontSize']) : '' ?>"
                class="absolute cursor-move select-none rounded border-2 px-2 py-1 text-[11px] font-medium text-slate-700 shadow-sm dark:text-slate-200"
                style="left: <?= $box['xMm'] * $pxPerMm ?>px; top: <?= $box['yMm'] * $pxPerMm ?>px; <?= $box['widthMm'] !== null ? 'width: ' . ($box['widthMm'] * $pxPerMm) . 'px;' : '' ?>"
            ><?= e($box['label']) ?></div>
        <?php endforeach; ?>

        <?php if ($hasFooter): ?>
            <!-- Document footer (configured below), live preview of its columns. -->
            <a
                href="#fusszeile"
                id="pdf-layout-footer-zone"
                class="absolute left-0 right-0 bottom-0 block border-t border-slate-400 bg-slate-50/60 hover:bg-brand-50/60 dark:bg-slate-800/40"
                style="top: <?= $footerTopMm * $pxPerMm ?>px;"
                title="<?= e(t('settings.pdf_layout.footer.zone_hint')) ?>"
            ><div data-footer-preview class="absolute inset-x-0 top-0 flex" style="padding: 0 <?= 40 * 25.4 / 72 * $pxPerMm ?>px;"></div></a>
        <?php endif; ?>
    </div>

    <div class="min-w-[220px] flex-1 space-y-4">
        <div id="pdf-layout-fields" class="space-y-3">
            <?php foreach ($boxes as $key => $box): ?>
                <div data-pdf-layout-field data-key="<?= e($key) ?>" class="rounded-md border border-slate-200 bg-white p-3 text-xs dark:border-slate-800 dark:bg-slate-900">
                    <div class="mb-1.5 flex items-center justify-between gap-2">
                        <span class="font-semibold text-slate-700 dark:text-slate-300"><?= e($box['label']) ?></span>
                        <span data-status class="ml-auto rounded px-1.5 py-0.5 text-[10px] font-medium"></span>
                        <button type="button" data-reset-element class="text-slate-400 hover:text-red-600 dark:hover:text-red-400"><?= e(t('settings.pdf_layout.reset_element')) ?></button>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 text-slate-500 dark:text-slate-400">
                        <span>X: <span data-display="x"><?= number_format($box['xMm'], 1) ?></span>mm</span>
                        <span>Y: <span data-display="y"><?= number_format($box['yMm'], 1) ?></span>mm</span>
                        <?php if ($box['widthMm'] !== null): ?>
                            <label class="flex items-center gap-1">
                                <?= e(t('settings.pdf_layout.width_label')) ?>
                                <input type="number" step="1" min="10" max="190" data-width-input value="<?= number_format($box['widthMm'], 0) ?>" class="w-16 rounded border border-slate-300 px-1 py-0.5 dark:border-slate-700 dark:bg-slate-950">
                            </label>
                        <?php endif; ?>
                        <?php if ($box['supportsFontSize']): ?>
                            <label class="flex items-center gap-1">
                                <?= e(t('settings.pdf_layout.font_size_label')) ?>
                                <input type="number" step="0.5" min="4" max="72" data-font-size-input value="<?= $box['fontSize'] !== null ? number_format($box['fontSize'], 1) : '' ?>" class="w-16 rounded border border-slate-300 px-1 py-0.5 dark:border-slate-700 dark:bg-slate-950">
                            </label>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="flex gap-2">
            <button type="button" id="pdf-layout-save" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700"><?= e(t('settings.pdf_layout.save')) ?></button>
            <button type="button" id="pdf-layout-reset-all" class="rounded-md border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"><?= e(t('settings.pdf_layout.reset_all')) ?></button>
        </div>
        <p class="text-xs text-slate-400 dark:text-slate-500"><?= e(t('settings.pdf_layout.legend')) ?></p>
    </div>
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
    var page = document.getElementById('pdf-layout-page');
    var pxPerMm = parseFloat(page.dataset.pxPerMm);
    var pageWidthMm = parseFloat(page.dataset.pageWidthMm);
    var pageHeightMm = parseFloat(page.dataset.pageHeightMm);
    var documentType = <?= json_encode($documentType->value) ?>;
    var saveUrl = '/einstellungen/pdf-layout?typ=' + encodeURIComponent(documentType);
    var labels = {
        auto: <?= json_encode(t('settings.pdf_layout.status_auto')) ?>,
        custom: <?= json_encode(t('settings.pdf_layout.status_custom')) ?>,
        unsaved: <?= json_encode(t('settings.pdf_layout.unsaved')) ?>
    };
    var dirty = false;

    function fieldFor(key) {
        return document.querySelector('[data-pdf-layout-field][data-key="' + key + '"]');
    }

    function boxFor(key) {
        return document.querySelector('[data-pdf-layout-box][data-key="' + key + '"]');
    }

    function clampMm(valueMm, maxMm) {
        return Math.max(0, Math.min(maxMm, valueMm));
    }

    // Grey box = block follows the automatic layout of the document,
    // brand-coloured box = own position (only those are saved).
    function renderState(box) {
        var custom = box.dataset.customized === '1';
        box.classList.toggle('border-brand-500', custom);
        box.classList.toggle('bg-brand-50/80', custom);
        box.classList.toggle('border-slate-300', !custom);
        box.classList.toggle('bg-slate-50/80', !custom);
        var field = fieldFor(box.dataset.key);
        var status = field ? field.querySelector('[data-status]') : null;
        if (status) {
            status.textContent = custom ? labels.custom : labels.auto;
            status.className = 'ml-auto rounded px-1.5 py-0.5 text-[10px] font-medium ' + (custom
                ? 'bg-brand-100 text-brand-700 dark:bg-brand-500/20 dark:text-brand-300'
                : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400');
        }
    }

    function markCustomized(box) {
        box.dataset.customized = '1';
        dirty = true;
        renderState(box);
    }

    function updateDisplays(box) {
        var field = fieldFor(box.dataset.key);
        if (!field) {
            return;
        }
        var xDisplay = field.querySelector('[data-display="x"]');
        var yDisplay = field.querySelector('[data-display="y"]');
        if (xDisplay) {
            xDisplay.textContent = (parseFloat(box.style.left) / pxPerMm).toFixed(1);
        }
        if (yDisplay) {
            yDisplay.textContent = (parseFloat(box.style.top) / pxPerMm).toFixed(1);
        }
    }

    document.querySelectorAll('[data-pdf-layout-box]').forEach(renderState);

    // Drag-and-drop je Box, per Maus (Touch wird hier bewusst nicht
    // unterstützt — Feinpositionierung per Finger ist unpraktikabel).
    document.querySelectorAll('[data-pdf-layout-box]').forEach(function (box) {
        var dragging = false;
        var moved = false;
        var startMouseX = 0;
        var startMouseY = 0;
        var startLeft = 0;
        var startTop = 0;

        box.addEventListener('mousedown', function (event) {
            dragging = true;
            moved = false;
            startMouseX = event.clientX;
            startMouseY = event.clientY;
            startLeft = parseFloat(box.style.left) || 0;
            startTop = parseFloat(box.style.top) || 0;
            box.classList.add('z-10', 'opacity-80');
            event.preventDefault();
        });

        document.addEventListener('mousemove', function (event) {
            if (!dragging) {
                return;
            }
            var dx = event.clientX - startMouseX;
            var dy = event.clientY - startMouseY;
            if (!moved && Math.abs(dx) + Math.abs(dy) < 3) {
                return; // a click is not a move
            }
            moved = true;
            box.style.left = clampMm((startLeft + dx) / pxPerMm, pageWidthMm - 5) * pxPerMm + 'px';
            box.style.top = clampMm((startTop + dy) / pxPerMm, pageHeightMm - 5) * pxPerMm + 'px';
            updateDisplays(box);
        });

        document.addEventListener('mouseup', function () {
            if (dragging) {
                dragging = false;
                box.classList.remove('z-10', 'opacity-80');
                if (moved) {
                    markCustomized(box);
                }
            }
        });
    });

    document.querySelectorAll('[data-width-input]').forEach(function (input) {
        input.addEventListener('input', function () {
            var box = boxFor(input.closest('[data-pdf-layout-field]').dataset.key);
            if (box && input.value !== '') {
                box.style.width = (parseFloat(input.value) * pxPerMm) + 'px';
                box.dataset.widthMm = input.value;
                markCustomized(box);
            }
        });
    });

    document.querySelectorAll('[data-font-size-input]').forEach(function (input) {
        input.addEventListener('input', function () {
            var box = boxFor(input.closest('[data-pdf-layout-field]').dataset.key);
            if (box) {
                box.dataset.fontSize = input.value;
                markCustomized(box);
            }
        });
    });

    // Back to the automatic position (saved with the next "Layout speichern").
    document.querySelectorAll('[data-reset-element]').forEach(function (button) {
        button.addEventListener('click', function () {
            var field = button.closest('[data-pdf-layout-field]');
            var box = boxFor(field.dataset.key);
            if (!box) {
                return;
            }
            box.style.left = parseFloat(box.dataset.defaultXMm) * pxPerMm + 'px';
            box.style.top = parseFloat(box.dataset.defaultYMm) * pxPerMm + 'px';
            box.dataset.widthMm = box.dataset.defaultWidthMm;
            box.dataset.fontSize = box.dataset.defaultFontSize;
            if (box.dataset.defaultWidthMm !== '') {
                box.style.width = parseFloat(box.dataset.defaultWidthMm) * pxPerMm + 'px';
            }
            var widthInput = field.querySelector('[data-width-input]');
            if (widthInput) {
                widthInput.value = box.dataset.defaultWidthMm !== '' ? Math.round(parseFloat(box.dataset.defaultWidthMm)) : '';
            }
            var fontInput = field.querySelector('[data-font-size-input]');
            if (fontInput) {
                fontInput.value = box.dataset.defaultFontSize !== '' ? parseFloat(box.dataset.defaultFontSize).toFixed(1) : '';
            }
            box.dataset.customized = '0';
            dirty = true;
            renderState(box);
            updateDisplays(box);
        });
    });

    function showFlash(message, isError) {
        var flash = document.getElementById('pdf-layout-flash');
        flash.textContent = message;
        flash.className = 'mb-4 rounded-md px-4 py-2 text-sm ' + (isError
            ? 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-300'
            : 'bg-green-50 text-green-700 dark:bg-green-900/30 dark:text-green-300');
    }

    // Only blocks with an own position are sent; all others keep the
    // automatic layout of the document.
    function collectPositions() {
        var positions = {};
        document.querySelectorAll('[data-pdf-layout-box][data-customized="1"]').forEach(function (box) {
            positions[box.dataset.key] = {
                x: parseFloat(box.style.left) / pxPerMm,
                y: parseFloat(box.style.top) / pxPerMm,
                width: box.dataset.widthMm ? box.dataset.widthMm : null,
                fontSize: box.dataset.fontSize ? box.dataset.fontSize : null
            };
        });

        return positions;
    }

    function save(positions) {
        var body = new URLSearchParams();
        Object.keys(positions).forEach(function (key) {
            var position = positions[key];
            body.append('positions[' + key + '][x]', position.x);
            body.append('positions[' + key + '][y]', position.y);
            if (position.width !== null) {
                body.append('positions[' + key + '][width]', position.width);
            }
            if (position.fontSize !== null) {
                body.append('positions[' + key + '][fontSize]', position.fontSize);
            }
        });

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
        save(collectPositions()).then(function (response) {
            if (response.ok) {
                dirty = false;
                showFlash(<?= json_encode(t('settings.pdf_layout.saved')) ?>, false);
            } else {
                showFlash(<?= json_encode(t('settings.pdf_layout.error_generic')) ?>, true);
            }
        }).catch(function () {
            showFlash(<?= json_encode(t('settings.pdf_layout.error_generic')) ?>, true);
        });
    });

    document.getElementById('pdf-layout-reset-all').addEventListener('click', function () {
        save({}).then(function () {
            dirty = false;
            window.location.reload();
        });
    });

    window.addEventListener('beforeunload', function (event) {
        if (dirty) {
            event.preventDefault();
            event.returnValue = labels.unsaved;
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

    var measure = document.createElement('canvas').getContext('2d');
    measure.font = '7.5px Helvetica, Arial, sans-serif';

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
        var availablePt = pageWidthMm / 25.4 * 72 - 80; // page width minus 2 x 40 pt margin
        var natural = columns.map(function (lines) {
            return Math.max.apply(null, lines.map(function (line) { return measure.measureText(line).width; })) + 8;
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
})();
</script>
