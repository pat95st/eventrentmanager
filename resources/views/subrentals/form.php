<?php
/** @var \App\Application\Subrental\Query\SubrentalDetail|null $detail */
/** @var \App\Domain\Subrental\Subrental|null $subrental */
/** @var \App\Domain\Supplier\Supplier[] $suppliers */
/** @var array<string, string> $errors */
/** @var array<string, mixed> $old */
/** @var list<array<string, mixed>> $items */
/** @var bool $itemsEditable */
/** @var array<string, string> $articleLabels */
/** @var string|null $rentalLabel */
/** @var \App\Domain\Subrental\SubrentalPricingMode[] $pricingModes */
/** @var \App\Domain\Manufacturer\Manufacturer[] $manufacturers */
/** @var \App\Domain\Category\Category[] $categories */

use App\Domain\Supplier\SupplierType;
use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\renderLiveSearchField;

$val = static fn (string $field, ?string $fallback = null): string => array_key_exists($field, $old) ? (string) ($old[$field] ?? '') : ($fallback ?? '');
$input = 'mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700';
$label = 'block text-xs font-medium text-slate-600 dark:text-slate-400';
$error = static fn (string $key): string => isset($errors[$key]) ? '<p class="mt-1 text-xs text-red-600 dark:text-red-400">' . e($errors[$key]) . '</p>' : '';

$selectedSupplier = $val('supplier_id', $subrental?->supplierId);
$rentalId = $val('rental_id', $subrental?->rentalId);
$directBilling = array_key_exists('direct_billing', $old) ? (bool) $old['direct_billing'] : ($subrental?->directBilling ?? false);
$backUrl = $subrental !== null ? '/fremdanmietungen/' . $subrental->id : '/fremdanmietungen';
$rentalSuppliers = array_values(array_filter($suppliers, static fn ($s) => $s->type === SupplierType::Zumietung));
$otherSuppliers = array_values(array_filter($suppliers, static fn ($s) => $s->type !== SupplierType::Zumietung));
?>

<div class="mb-6">
    <a href="<?= e($backUrl) ?>" class="text-sm text-slate-500 hover:underline dark:text-slate-400">← Zurück</a>
    <h1 class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100">
        <?= $subrental !== null ? 'Fremdanmietung ' . e($subrental->subrentalNumber) . ' bearbeiten' : 'Neue Fremdanmietung' ?>
    </h1>
</div>

<form method="post" action="<?= $subrental !== null ? '/fremdanmietungen/' . e($subrental->id) : '/fremdanmietungen' ?>"
      class="space-y-5 rounded-lg border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
    <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
            <label for="supplier_id" class="<?= $label ?>">Lieferant</label>
            <select id="supplier_id" name="supplier_id" class="<?= $input ?>">
                <option value="">– bitte wählen –</option>
                <?php if ($rentalSuppliers !== []): ?>
                    <optgroup label="Zumietung">
                        <?php foreach ($rentalSuppliers as $supplier): ?>
                            <option value="<?= e($supplier->id) ?>" <?= $selectedSupplier === $supplier->id ? 'selected' : '' ?>><?= e($supplier->name) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endif; ?>
                <?php if ($otherSuppliers !== []): ?>
                    <optgroup label="Weitere Lieferanten">
                        <?php foreach ($otherSuppliers as $supplier): ?>
                            <option value="<?= e($supplier->id) ?>" <?= $selectedSupplier === $supplier->id ? 'selected' : '' ?>><?= e($supplier->name) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endif; ?>
            </select>
            <?= $error('supplierId') ?>
        </div>
        <div>
            <label for="rental_id" class="<?= $label ?>">Veranstaltung (optional)</label>
            <div class="mt-1">
                <?php renderLiveSearchField('rental_id', '/veranstaltungen/suche', $rentalId !== '' ? $rentalId : null, $rentalLabel, 'Veranstaltung suchen …', $errors['rentalId'] ?? null, 'select'); ?>
            </div>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Ohne Veranstaltung erhöht das Material nur die Verfügbarkeit im Zeitraum.</p>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
        <div>
            <label for="rent_from" class="<?= $label ?>">Mietbeginn</label>
            <input type="date" id="rent_from" name="rent_from" value="<?= e($val('rent_from', $subrental?->rentFrom->format('Y-m-d'))) ?>" class="<?= $input ?>">
            <?= $error('rentFrom') ?>
        </div>
        <div>
            <label for="rent_until" class="<?= $label ?>">Mietende</label>
            <input type="date" id="rent_until" name="rent_until" value="<?= e($val('rent_until', $subrental?->rentUntil->format('Y-m-d'))) ?>" class="<?= $input ?>">
            <?= $error('rentUntil') ?>
        </div>
        <div>
            <label for="return_due_date" class="<?= $label ?>">Rückgabe bis (Datum)</label>
            <input type="date" id="return_due_date" name="return_due_date" value="<?= e($val('return_due_date', $subrental?->returnDueAt->format('Y-m-d'))) ?>" class="<?= $input ?>">
            <?= $error('returnDueAt') ?>
        </div>
        <div>
            <label for="return_due_time" class="<?= $label ?>">Uhrzeit</label>
            <input type="time" id="return_due_time" name="return_due_time" value="<?= e($val('return_due_time', $subrental?->returnDueAt->format('H:i') ?? '18:00')) ?>" class="<?= $input ?>">
        </div>
    </div>
    <p class="-mt-3 text-xs text-slate-500 dark:text-slate-400">Das Material zählt vom Mietbeginn bis zum Mietende zur Verfügbarkeit. Ohne Angabe gilt das Mietende als Rückgabefrist.</p>

    <div>
        <label class="inline-flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
            <input type="checkbox" name="direct_billing" value="1" <?= $directBilling ? 'checked' : '' ?> class="mt-0.5 rounded border-slate-300 dark:border-slate-700">
            <span>
                Lieferant rechnet direkt mit dem Veranstalter ab
                <span class="block text-xs text-slate-500 dark:text-slate-400">Gilt für die gesamte Fremdanmietung inkl. Nebenkosten. Nur mit verknüpfter Veranstaltung möglich; die Kosten werden in der Kalkulation nur informativ gezeigt.</span>
            </span>
        </label>
        <?= $error('directBilling') ?>
    </div>

    <div class="border-t border-slate-100 pt-4 dark:border-slate-800">
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300">Positionen</h2>
            <?php if ($itemsEditable): ?>
                <div class="flex flex-wrap gap-2">
                    <button type="button" id="subrental-item-add" class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">+ Artikel</button>
                    <button type="button" id="subrental-item-add-text" class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">+ Freitext</button>
                    <button type="button" id="subrental-article-quick" class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">+ Neuer Artikel ohne Bestand</button>
                </div>
            <?php endif; ?>
        </div>
        <?= $error('items') ?>
        <?php if ($itemsEditable): ?>
            <p class="mb-2 text-xs text-slate-500 dark:text-slate-400">Katalogartikel zählen zur Verfügbarkeit, Freitext-Positionen (z. B. Transport) nur zu den Kosten. Alle Preise netto.</p>
            <div id="subrental-items" class="space-y-2"></div>
        <?php else: ?>
            <p class="rounded-md bg-slate-50 p-3 text-sm text-slate-600 dark:bg-slate-800 dark:text-slate-400">
                Die Positionen können nicht mehr geändert werden, da bereits Material erhalten oder ausgegeben wurde. Mengen und Seriennummern werden auf der Detailseite gebucht.
            </p>
        <?php endif; ?>
    </div>

    <div class="grid grid-cols-1 gap-4 border-t border-slate-100 pt-4 sm:grid-cols-3 dark:border-slate-800">
        <div>
            <label for="extra_costs" class="<?= $label ?>">Nebenkosten (netto)</label>
            <input type="text" inputmode="decimal" id="extra_costs" name="extra_costs" value="<?= e($val('extra_costs', $subrental !== null && (float) $subrental->extraCosts > 0 ? $subrental->extraCosts : '')) ?>" placeholder="0,00" class="<?= $input ?>">
            <?= $error('extraCosts') ?>
        </div>
        <div class="sm:col-span-2">
            <label for="extra_costs_note" class="<?= $label ?>">Beschreibung der Nebenkosten</label>
            <input type="text" id="extra_costs_note" name="extra_costs_note" maxlength="255" value="<?= e($val('extra_costs_note', $subrental?->extraCostsNote)) ?>" placeholder="z. B. Transport, Versicherung" class="<?= $input ?>">
        </div>
    </div>

    <div>
        <label for="note" class="<?= $label ?>">Anmerkung (erscheint auf der Bestellung an den Lieferanten)</label>
        <textarea id="note" name="note" rows="3" class="<?= $input ?>"><?= e($val('note', $subrental?->note)) ?></textarea>
    </div>

    <div class="form-actions flex items-center gap-3 border-t border-slate-100 pt-4 dark:border-slate-800">
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Speichern</button>
        <a href="<?= e($backUrl) ?>" class="text-sm text-slate-500 hover:underline dark:text-slate-400">Abbrechen</a>
    </div>
</form>

<?php if ($itemsEditable): ?>
<template id="subrental-item-template">
    <div class="subrental-item-row flex flex-wrap items-end gap-2 rounded-md border border-slate-200 p-3 dark:border-slate-700">
        <input type="hidden" name="item_id[]" class="subrental-item-id" value="">
        <div class="subrental-item-article min-w-[200px] flex-1">
            <label class="block text-xs text-slate-500 dark:text-slate-400">Artikel</label>
            <div class="mt-1">
                <?php renderLiveSearchField('article_id[]', '/artikel/suche', null, null, 'Artikel suchen …', null, 'select', false, false); ?>
            </div>
        </div>
        <div class="subrental-item-text hidden min-w-[200px] flex-1">
            <label class="block text-xs text-slate-500 dark:text-slate-400">Bezeichnung (Freitext)</label>
            <input type="text" name="description[]" maxlength="255" class="subrental-item-description mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
        </div>
        <div class="w-20">
            <label class="block text-xs text-slate-500 dark:text-slate-400">Menge</label>
            <input type="number" name="quantity[]" min="1" value="1" class="subrental-item-quantity mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
        </div>
        <div class="w-40">
            <label class="block text-xs text-slate-500 dark:text-slate-400">Preisart</label>
            <select name="pricing_mode[]" class="subrental-item-mode mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
                <?php foreach ($pricingModes as $mode): ?>
                    <option value="<?= e($mode->value) ?>"><?= e($mode->label()) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="w-28">
            <label class="block text-xs text-slate-500 dark:text-slate-400">Preis (netto)</label>
            <input type="text" name="unit_price[]" inputmode="decimal" placeholder="0,00" class="subrental-item-price mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
        </div>
        <div class="min-w-[160px] flex-1">
            <label class="block text-xs text-slate-500 dark:text-slate-400">Seriennummern des Lieferanten</label>
            <input type="text" name="supplier_serials[]" class="subrental-item-serials mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
        </div>
        <button type="button" class="subrental-item-remove rounded-md border border-red-300 px-2.5 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50 dark:border-red-700 dark:text-red-400 dark:hover:bg-red-950/40">Entfernen</button>
    </div>
</template>

<dialog id="subrental-article-dialog" class="w-full max-w-lg rounded-lg border border-slate-200 bg-white p-0 shadow-xl backdrop:bg-slate-900/40 dark:border-slate-800 dark:bg-slate-900">
    <form method="dialog" id="subrental-article-form" class="space-y-4 p-6">
        <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Neuer Artikel ohne eigenen Bestand</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400">Der Artikel wird im Katalog angelegt (ohne Inventarnummern) und als Position übernommen. Er kann später wie jeder Artikel ergänzt werden.</p>
        <div>
            <label class="<?= $label ?>">Hersteller</label>
            <select name="manufacturer_id" class="<?= $input ?>" required>
                <option value="">– bitte wählen –</option>
                <?php foreach ($manufacturers as $manufacturer): ?>
                    <option value="<?= e($manufacturer->id) ?>"><?= e($manufacturer->name) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="<?= $label ?>">Produktname</label>
            <input type="text" name="name" class="<?= $input ?>" required>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="<?= $label ?>">Präfix</label>
                <input type="text" name="prefix" maxlength="10" class="<?= $input ?> uppercase" required>
            </div>
            <div>
                <label class="<?= $label ?>">Kategorie</label>
                <select name="category_id" class="<?= $input ?>">
                    <option value="">– keine –</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= e($category->id) ?>"><?= e($category->name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <p id="subrental-article-errors" class="hidden text-xs text-red-600 dark:text-red-400"></p>
        <div class="flex items-center gap-3">
            <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Anlegen und übernehmen</button>
            <button type="button" id="subrental-article-cancel" class="text-sm text-slate-500 hover:underline dark:text-slate-400">Abbrechen</button>
        </div>
    </form>
</dialog>

<script>
(function () {
    var ARTICLE_LABELS = <?= json_encode((object) $articleLabels, JSON_THROW_ON_ERROR) ?>;
    var EXISTING_ITEMS = <?= json_encode(array_values($items), JSON_THROW_ON_ERROR) ?>;
    var CSRF = <?= json_encode(\App\Infrastructure\Http\Csrf::token(), JSON_THROW_ON_ERROR) ?>;

    var container = document.getElementById('subrental-items');
    var template = document.getElementById('subrental-item-template');

    function addRow(data, freeText) {
        data = data || {};
        var fragment = template.content.cloneNode(true);
        var row = fragment.querySelector('.subrental-item-row');
        var articleBox = row.querySelector('.subrental-item-article');
        var textBox = row.querySelector('.subrental-item-text');
        var articleWidget = row.querySelector('[data-live-search]');
        var articleInput = articleWidget.querySelector('[data-live-search-input]');
        var articleHidden = articleWidget.querySelector('[data-live-search-value]');

        var isText = freeText || (!data.article_id && data.description);
        if (isText) {
            articleBox.classList.add('hidden');
            textBox.classList.remove('hidden');
        }
        if (data.id) { row.querySelector('.subrental-item-id').value = data.id; }
        if (data.article_id) {
            articleHidden.value = data.article_id;
            articleInput.value = data.article_label || ARTICLE_LABELS[data.article_id] || '';
        }
        if (data.description) { row.querySelector('.subrental-item-description').value = data.description; }
        if (data.quantity) { row.querySelector('.subrental-item-quantity').value = data.quantity; }
        if (data.pricing_mode) { row.querySelector('.subrental-item-mode').value = data.pricing_mode; }
        if (data.unit_price !== undefined) { row.querySelector('.subrental-item-price').value = data.unit_price; }
        if (data.supplier_serials) { row.querySelector('.subrental-item-serials').value = data.supplier_serials; }

        row.querySelector('.subrental-item-remove').addEventListener('click', function () { row.remove(); });
        container.appendChild(row);
        window.LiveSearch.init(row);

        return row;
    }

    document.getElementById('subrental-item-add').addEventListener('click', function () { addRow(); });
    document.getElementById('subrental-item-add-text').addEventListener('click', function () { addRow({}, true); });

    // Quick-create of an article without own stock.
    var dialog = document.getElementById('subrental-article-dialog');
    var dialogForm = document.getElementById('subrental-article-form');
    var dialogErrors = document.getElementById('subrental-article-errors');
    document.getElementById('subrental-article-quick').addEventListener('click', function () {
        dialogErrors.classList.add('hidden');
        dialog.showModal();
    });
    document.getElementById('subrental-article-cancel').addEventListener('click', function () { dialog.close(); });
    dialogForm.addEventListener('submit', function (event) {
        event.preventDefault();
        var body = new FormData(dialogForm);
        body.append('csrf_token', CSRF);
        fetch('/fremdanmietungen/artikel', {
            method: 'POST',
            body: body,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json().then(function (json) { return { ok: response.ok, json: json }; });
        }).then(function (result) {
            if (!result.ok) {
                var messages = result.json && result.json.errors ? Object.values(result.json.errors) : ['Der Artikel konnte nicht angelegt werden.'];
                dialogErrors.textContent = messages.join(' ');
                dialogErrors.classList.remove('hidden');
                return;
            }
            ARTICLE_LABELS[result.json.id] = result.json.label;
            addRow({ article_id: result.json.id, article_label: result.json.label });
            dialogForm.reset();
            dialog.close();
        }).catch(function () {
            dialogErrors.textContent = 'Der Artikel konnte nicht angelegt werden.';
            dialogErrors.classList.remove('hidden');
        });
    });

    function renderInitialRows() {
        if (EXISTING_ITEMS.length > 0) {
            EXISTING_ITEMS.forEach(function (item) { addRow(item); });
        } else {
            addRow();
        }
    }
    if (window.LiveSearch) { renderInitialRows(); } else { document.addEventListener('DOMContentLoaded', renderInitialRows); }
})();
</script>
<?php endif; ?>
