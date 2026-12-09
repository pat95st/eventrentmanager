<?php
/** @var \App\Domain\Article\Article|null $article */
/** @var \App\Domain\Manufacturer\Manufacturer[] $manufacturers */
/** @var \App\Domain\Category\Category[] $categories */
/** @var array<string, string> $errors */
/** @var array<string, mixed> $old */
/** @var string|null $editingId */
/** @var \App\Domain\PowerDistributor\PowerDistributor|null $powerDistributor gespeicherte Stromverteiler-Angaben (Migration 117) */
/** @var string|null $powerDistributorCategoryId Kategorie "Stromverteiler" (Migration 118) */

use App\Domain\Article\ProtectionClass;
use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\renderLiveSearchField;
use function App\Infrastructure\Http\t;

$byParent = [];
foreach ($categories as $category) {
    $byParent[$category->parentId ?? ''][] = $category;
}

$val = fn (string $field, ?string $fallback = null) => $old[$field] ?? $fallback ?? '';
$powerDistributor ??= null;
// Stromverteiler (Migration 117): nach Validierungsfehler aus $old, sonst aus den gespeicherten Angaben.
$powerDistributorCategoryId ??= null;
// Stromverteiler = Kategorie "Stromverteiler" gewählt (Migration 118).
$isPowerDistributor = $powerDistributorCategoryId !== null && $val('category_id', $article?->categoryId) === $powerDistributorCategoryId;
// Inspections (migration 190): assigned inspection types with optional article specific interval.
/** @var \App\Domain\Inspection\InspectionType[] $inspectionTypes */
$inspectionTypes ??= [];
/** @var array<string, ?int> $articleInspectionAssignments */
$articleInspectionAssignments ??= [];
$selectedInspectionTypeIds = array_key_exists('inspection_type_ids', $old) && is_array($old['inspection_type_ids'])
    ? array_values($old['inspection_type_ids'])
    : array_keys($articleInspectionAssignments);
$inspectionIntervalValues = array_key_exists('inspection_intervals', $old) && is_array($old['inspection_intervals'])
    ? $old['inspection_intervals']
    : array_map(static fn (?int $months) => $months !== null ? (string) $months : '', $articleInspectionAssignments);
$needsProtectionClass = $isPowerDistributor;
foreach ($inspectionTypes as $inspectionTypeOption) {
    if (in_array($inspectionTypeOption->id, $selectedInspectionTypeIds, true) && $inspectionTypeOption->hasClassDependentFields()) {
        $needsProtectionClass = true;
    }
}
$hasInspectionTypes = $selectedInspectionTypeIds !== [] || $isPowerDistributor;
// Leitungen (Migration 125): Kategorie "Leitungen" gewählt.
$cable ??= null;
$cableCategoryId ??= null;
$cableSettings ??= null;
$isCable = $cableCategoryId !== null && $val('category_id', $article?->categoryId) === $cableCategoryId;
// Digitale Stagebox (Migration 152): Kategorie "Digitale Stagebox" gewählt.
/** @var \App\Application\DigitalStagebox\Query\ArticleDigitalStageboxDetail|null $digitalStagebox */
$digitalStagebox ??= null;
$digitalStageboxCategoryId ??= null;
/** @var \App\Application\DigitalStagebox\Query\DigitalStageboxSettings|null $digitalStageboxSettings */
$digitalStageboxSettings ??= null;
$isDigitalStagebox = $digitalStageboxCategoryId !== null && $val('category_id', $article?->categoryId) === $digitalStageboxCategoryId;
// Mixing console (migration 154): category "Tonmischpult" selected.
/** @var \App\Application\MixingConsole\Query\ArticleMixingConsoleDetail|null $mixingConsole */
$mixingConsole ??= null;
$mixingConsoleCategoryId ??= null;
/** @var \App\Application\MixingConsole\Query\MixingConsoleFormData|null $mixingConsoleFormData */
$mixingConsoleFormData ??= null;
$isMixingConsole = $mixingConsoleCategoryId !== null && $val('category_id', $article?->categoryId) === $mixingConsoleCategoryId;
$protectionClassValue = $val('protection_class', $article?->protectionClass?->value ?? ($isPowerDistributor ? 'I' : null));
// Neue Artikel sind standardmäßig abrechenbar; nur wer bewusst das Häkchen
// entfernt (z. B. für Zubehör wie Kabel), bekommt is_billable = false.
$isBillable = array_key_exists('is_billable', $old)
    ? (bool) $old['is_billable']
    : ($article?->isBillable ?? true);
$is19Inch = array_key_exists('is_19_inch', $old)
    ? (bool) $old['is_19_inch']
    : ($article?->is19Inch ?? false);
// Migration 128: Einbaubreite (19 Zoll / 9,5 Zoll)
$rackWidthValue = array_key_exists('rack_width', $old) && $old['rack_width'] !== null
    ? (string) $old['rack_width']
    : ($article?->rackWidth->value ?? \App\Domain\Rack\RackWidth::Full->value);
// Networks (migration 155): network interface of the article (not for cables).
/** @var \App\Application\Network\Query\ArticleNetworkOverview|null $networkOverview */
$networkOverview ??= null;
$hasNetworkInterface = array_key_exists('has_network_interface', $old)
    ? (bool) $old['has_network_interface']
    : ($networkOverview?->settings?->hasNetworkInterface ?? false);
$requiresDhcp = array_key_exists('requires_dhcp', $old)
    ? (bool) $old['requires_dhcp']
    : ($networkOverview?->settings?->requiresDhcp ?? false);
// Power planning (migrations 159, 173): peak and average power in watts (not for cables, power distributors and bundles).
/** @var \App\Domain\PowerPlan\ArticlePower|null $articlePower */
$articlePower ??= null;
$inputPowerValue = array_key_exists('input_power_w', $old) ? (string) $old['input_power_w'] : (string) ($articlePower?->peakW ?? '');
$avgPowerValue = array_key_exists('avg_power_w', $old) ? (string) $old['avg_power_w'] : (string) ($articlePower?->averageW ?? '');
$hasFirmware = array_key_exists('has_firmware', $old)
    ? (bool) $old['has_firmware']
    : ($article?->hasFirmware ?? false);
// Bundles (Migration 107)
$notRentableIndividually = array_key_exists('not_rentable_individually', $old)
    ? (bool) $old['not_rentable_individually']
    : !($article?->isRentableIndividually ?? true);
$isBundle = array_key_exists('is_bundle', $old)
    ? (bool) $old['is_bundle']
    : ($article?->isBundle ?? false);
$bundleComponentRows ??= [];
?>

<div class="mb-6">
    <a href="<?= $article !== null ? '/artikel/' . e($article->id) : '/artikel' ?>" class="text-sm text-slate-500 hover:underline dark:text-slate-400"><?= e(t('articles.form.back')) ?></a>
    <h1 class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100"><?= $editingId !== null ? e(t('articles.edit')) : ($article !== null ? 'Artikel duplizieren' : e(t('articles.new'))) ?></h1>
<?php if ($article !== null && $editingId === null): ?>
    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Kopie von „<?= e($article->name) ?>“ – bitte ein neues Präfix für die Inventurnummern vergeben. Zubehör und Vor-Ausgabe-Checks werden mit übernommen, Inventurnummern und Bilder nicht.</p>
<?php endif; ?>
</div>

<form
    method="post"
    action="<?= $editingId !== null ? '/artikel/' . e($editingId) : '/artikel' ?>"
    class="space-y-5 rounded-lg border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900"
>
    <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">
    <?php if ($article !== null && $editingId === null): /* Duplizieren: Quelle für Zubehör/Checks */ ?><input type="hidden" name="duplicate_of" value="<?= e($article->id) ?>"><?php endif; ?>
    <div>
        <label for="name" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('articles.form.product_name')) ?></label>
        <input type="text" id="name" name="name" required
               value="<?= e($val('name', $article?->name)) ?>"
               class="mt-1 w-full rounded-md border <?= isset($errors['name']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
        <?php if (isset($errors['name'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['name']) ?></p><?php endif; ?>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div>
            <label for="manufacturer_id" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('articles.form.manufacturer')) ?></label>
            <div class="mt-1">
                <?php
                $selectedManufacturer = $val('manufacturer_id', $article?->manufacturerId);
                $selectedManufacturerLabel = null;
                foreach ($manufacturers as $manufacturer) {
                    if ($manufacturer->id === $selectedManufacturer) {
                        $selectedManufacturerLabel = $manufacturer->name;
                        break;
                    }
                }
                renderLiveSearchField(
                    'manufacturer_id',
                    '/hersteller/suche',
                    $selectedManufacturer !== '' ? $selectedManufacturer : null,
                    $selectedManufacturerLabel,
                    t('articles.form.manufacturer_placeholder'),
                    $errors['manufacturerId'] ?? null,
                    'select',
                    true,
                );
                ?>
            </div>
            <p class="mt-1 text-xs text-slate-400 dark:text-slate-500"><?= e(t('articles.form.manufacturer_hint')) ?></p>
        </div>

        <div>
            <label for="prefix" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('articles.form.prefix')) ?></label>
            <input type="text" id="prefix" name="prefix" required maxlength="10" placeholder="z. B. AKS"
                   value="<?= e($val('prefix', $article?->prefix)) ?>"
                   class="mt-1 w-full rounded-md border <?= isset($errors['prefix']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 font-mono text-sm uppercase focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
            <?php if (isset($errors['prefix'])): ?>
                <p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['prefix']) ?></p>
            <?php else: ?>
                <p class="mt-1 text-xs text-slate-400 dark:text-slate-500"><?= e(t('articles.form.prefix_hint')) ?></p>
            <?php endif; ?>
        </div>

        <div>
            <label for="category_id" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('articles.form.category')) ?></label>
            <select id="category_id" name="category_id"
                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
                <option value=""><?= e(t('articles.form.category_none')) ?></option>
                <?php
                $selectedCategory = $val('category_id', $article?->categoryId);
                // Leitungen haben ein eigenes Formular ("Neuer Artikel › Leitung"), daher hier nicht wählbar.
                $hiddenCategoryId = $cableCategoryId !== null && $selectedCategory !== $cableCategoryId ? $cableCategoryId : null;
                $renderOptions = function (?string $parentId, int $depth) use (&$renderOptions, &$byParent, $selectedCategory, $hiddenCategoryId) {
                    foreach ($byParent[$parentId ?? ''] ?? [] as $category) {
                        if ($category->id === $hiddenCategoryId) {
                            continue;
                        }
                        $selected = $selectedCategory === $category->id ? 'selected' : '';
                        echo '<option value="' . e($category->id) . '" ' . $selected . '>' . str_repeat('— ', $depth) . e($category->name) . '</option>';
                        $renderOptions($category->id, $depth + 1);
                    }
                };
                $renderOptions(null, 0);
                ?>
            </select>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div>
            <label for="weight_value" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('articles.form.weight')) ?></label>
            <div class="mt-1 flex gap-2">
                <input type="number" step="any" min="0" id="weight_value" name="weight_value"
                       value="<?= e($val('weight_value', $article?->weightValue)) ?>"
                       class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
                <?php $selectedUnit = $val('weight_unit', $article?->weightUnit ?? 'g'); ?>
                <select name="weight_unit" class="w-24 rounded-md border border-slate-300 px-2 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
                    <option value="g" <?= $selectedUnit === 'g' ? 'selected' : '' ?>>g</option>
                    <option value="kg" <?= $selectedUnit === 'kg' ? 'selected' : '' ?>>kg</option>
                </select>
            </div>
        </div>
        <div>
            <label for="dimensions" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('articles.form.dimensions')) ?></label>
            <input type="text" id="dimensions" name="dimensions" placeholder="z. B. 24 x 8 x 22 cm"
                   value="<?= e($val('dimensions', $article?->dimensions)) ?>"
                   class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
        </div>
        <div>
            <label for="purchase_price" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('articles.form.purchase_price')) ?></label>
            <input type="number" step="0.01" min="0" id="purchase_price" name="purchase_price" placeholder="z. B. 199.99"
                   value="<?= e($val('purchase_price', $article?->purchasePrice)) ?>"
                   class="mt-1 w-full rounded-md border <?= isset($errors['purchasePrice']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
            <?php if (isset($errors['purchasePrice'])): ?>
                <p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['purchasePrice']) ?></p>
            <?php else: ?>
                <p class="mt-1 text-xs text-slate-400 dark:text-slate-500"><?= e(t('articles.form.purchase_price_hint')) ?></p>
            <?php endif; ?>
        </div>
        <?php if (\App\Infrastructure\Http\DamageLookup::isAvailable()): ?>
            <div>
                <label for="replacement_value" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Wiederbeschaffungswert <span class="font-normal text-slate-400">(optional)</span></label>
                <input type="hidden" name="replacement_value_section" value="1">
                <input type="text" inputmode="decimal" id="replacement_value" name="replacement_value" placeholder="z. B. 249,00"
                       value="<?= e((string) ($old['replacement_value'] ?? (($rv = \App\Infrastructure\Http\DamageLookup::replacementValue($article?->id ?? ($old['duplicate_of'] ?? null))) !== null ? number_format((float) $rv, 2, ',', '') : ''))) ?>"
                       class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
                <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">Je Exemplar, wird bei Verlust oder Totalschaden als Schadensbetrag vorgeschlagen (sonst der Einkaufspreis).</p>
            </div>
        <?php endif; ?>
        <?php if (\App\Infrastructure\Http\DepositLookup::isAvailable()): ?>
            <div>
                <label for="deposit_amount" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Kaution je Stück <span class="font-normal text-slate-400">(optional)</span></label>
                <input type="hidden" name="deposit_section" value="1">
                <input type="text" inputmode="decimal" id="deposit_amount" name="deposit_amount" placeholder="z. B. 100,00"
                       value="<?= e((string) ($old['deposit_amount'] ?? (($dep = \App\Infrastructure\Http\DepositLookup::articleDeposit($article?->id ?? ($old['duplicate_of'] ?? null))) !== null ? number_format((float) $dep, 2, ',', '') : ''))) ?>"
                       class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
                <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">Die Kaution einer Veranstaltung ist die Summe über alle Artikel (Regeln je Kundenart unter Einstellungen › Kautionen &amp; Schäden).</p>
            </div>
        <?php endif; ?>
        <?php if (\App\Infrastructure\Http\CurrentValueLookup::isAvailable()): ?>
            <div>
                <label for="fixed_current_value" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Fester Zeitwert <span class="font-normal text-slate-400">(optional)</span></label>
                <input type="hidden" name="fixed_current_value_section" value="1">
                <input type="number" step="0.01" min="0" id="fixed_current_value" name="fixed_current_value" placeholder="z. B. 15,00"
                       value="<?= e((string) ($old['fixed_current_value'] ?? \App\Infrastructure\Http\CurrentValueLookup::articleFixedValue($article?->id ?? ($old['duplicate_of'] ?? null)) ?? '')) ?>"
                       class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
                <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">Zeitwert je Exemplar für die Versicherungsliste, gilt für alle Inventarnummern ohne eigenen Zeitwert (z. B. Kabel).</p>
            </div>
        <?php endif; ?>
    </div>

    <div class="space-y-6">
    <fieldset id="inspection_types_field" class="rounded-md border border-slate-200 p-3 dark:border-slate-700">
        <legend class="px-1 text-xs font-semibold text-slate-700 dark:text-slate-300"><?= e(t('articles.form.inspections')) ?></legend>
        <input type="hidden" name="inspection_types_submitted" value="1">
        <?php if ($inspectionTypes === []): ?>
            <p class="text-xs text-slate-500 dark:text-slate-400"><?= e(t('articles.form.inspections_none')) ?></p>
        <?php endif; ?>
        <div class="space-y-2">
            <?php foreach ($inspectionTypes as $inspectionTypeOption): ?>
                <?php
                $isChecked = in_array($inspectionTypeOption->id, $selectedInspectionTypeIds, true);
                $isForcedElectrical = $inspectionTypeOption->systemKey === \App\Domain\Inspection\InspectionType::SYSTEM_ELECTRICAL;
                if (!$inspectionTypeOption->isActive && !$isChecked) { continue; }
                ?>
                <div class="flex flex-wrap items-center gap-3">
                    <label class="flex min-w-[14rem] flex-1 items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                        <input type="checkbox" name="inspection_type_ids[]" value="<?= e($inspectionTypeOption->id) ?>"
                               data-inspection-type data-class-dependent="<?= $inspectionTypeOption->hasClassDependentFields() ? '1' : '0' ?>" <?= $isForcedElectrical ? 'data-electrical' : '' ?>
                               <?= $isChecked || ($isForcedElectrical && $isPowerDistributor) ? 'checked' : '' ?>>
                        <?= e($inspectionTypeOption->name) ?><?= $inspectionTypeOption->isActive ? '' : ' (deaktiviert)' ?>
                        <?php if ($isForcedElectrical): ?><span data-electrical-forced-hint class="text-xs text-slate-500 dark:text-slate-400 <?= $isPowerDistributor ? '' : 'hidden' ?>">(bei Stromverteilern immer erforderlich)</span><?php endif; ?>
                    </label>
                    <label class="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                        <?= e(t('articles.form.inspection_interval')) ?>
                        <input type="number" min="1" max="240" name="inspection_intervals[<?= e($inspectionTypeOption->id) ?>]" value="<?= e((string) ($inspectionIntervalValues[$inspectionTypeOption->id] ?? '')) ?>"
                               placeholder="<?= e($inspectionTypeOption->intervalMonths !== null ? (string) $inspectionTypeOption->intervalMonths : '–') ?>" class="w-20 rounded-md border border-slate-300 px-2 py-1 text-sm dark:border-slate-700">
                        <?= e(t('articles.form.inspection_interval_months')) ?>
                    </label>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if (isset($errors['inspectionTypeIds'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['inspectionTypeIds']) ?></p><?php endif; ?>
        <p class="mt-2 text-xs text-slate-400 dark:text-slate-500"><?= e(t('articles.form.inspections_hint')) ?></p>
    </fieldset>

    <div class="flex flex-wrap items-center gap-6">
        <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
            <input type="checkbox" id="is_19_inch" name="is_19_inch" value="1" <?= $is19Inch ? 'checked' : '' ?>>
            <?= e(t('articles.form.is_19_inch_checkbox')) ?>
        </label>
    </div>

    <div id="protection_class_field" class="max-w-xs <?= $hasInspectionTypes ? '' : 'hidden' ?>" data-required="<?= $needsProtectionClass ? '1' : '0' ?>">
        <label for="protection_class" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('articles.form.protection_class')) ?></label>
        <select id="protection_class" name="protection_class"
                class="mt-1 w-full rounded-md border <?= isset($errors['protectionClass']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
            <option value=""><?= e(t('articles.form.protection_class_placeholder')) ?></option>
            <?php foreach (ProtectionClass::all() as $pcOption): ?>
                <option value="<?= e($pcOption->value) ?>" <?= $protectionClassValue === $pcOption->value ? 'selected' : '' ?>><?= e($pcOption->label()) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if (isset($errors['protectionClass'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['protectionClass']) ?></p><?php endif; ?>
    </div>

    <!-- Stromverteiler (Migration 117/118): erscheint bei Kategorie "Stromverteiler" -->
    <div id="power_distributor_section" class="rounded-md border border-amber-300 bg-amber-50/40 p-4 dark:border-amber-700 dark:bg-amber-950/20 <?= $isPowerDistributor ? '' : 'hidden' ?>" data-power-distributor-category="<?= e((string) $powerDistributorCategoryId) ?>">
        <input type="hidden" name="power_distributor_section" value="1">
        <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">Stromverteiler</p>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Zuleitung, FI/LS und Abgänge erfassen. Die Elektroprüfung ist bei Stromverteilern immer erforderlich (Standard Schutzklasse I). Andere Kategorie wählen, wenn der Artikel kein Stromverteiler ist.</p>
        <div id="power_distributor_fields" class="mt-4">
            <?= \App\Infrastructure\Http\View::render('power-distributors/_fields', [
                'distributor' => $powerDistributor,
                'old' => array_key_exists('power_distributor', $old) ? $old['power_distributor'] : null,
                'errors' => $errors,
            ]) ?>
        </div>
    </div>

    <!-- Leitungen (Migration 125): erscheint bei Kategorie "Leitungen" -->
    <?php if ($cableCategoryId !== null && $cableSettings !== null): ?>
    <?php
        $cableTypeSelected = $val('cable_type_id', $cable?->cable->cableTypeId);
        $cableConnectorA = $val('cable_connector_a', $cable?->cable->connectorAId);
        $cableConnectorB = $val('cable_connector_b', $cable?->cable->connectorBId);
        $cableLength = $val('cable_length', $cable !== null ? rtrim(rtrim(number_format((float) $cable->cable->lengthM, 2, ',', ''), '0'), ',') : null);
        $cableErr = fn (string $key) => isset($errors[$key]) ? '<p class="mt-1 text-xs text-red-600 dark:text-red-400">' . e($errors[$key]) . '</p>' : '';
        $cableInput = 'mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700';
    ?>
    <div id="cable_section" class="rounded-md border border-brand-200 bg-brand-50 p-4 dark:border-brand-800 dark:bg-brand-950/40 <?= $isCable ? '' : 'hidden' ?>"
         data-cable-category="<?= e($cableCategoryId) ?>"
         data-cable-config="<?= e((string) json_encode($cableSettings->formConfig(), JSON_UNESCAPED_UNICODE)) ?>"
         data-new-article="<?= $article === null ? '1' : '0' ?>">
        <input type="hidden" name="cable_section" value="1">
        <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">Leitung</p>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Leitungstyp, Länge und die beiden Steckverbinder wählen – angeboten werden nur Steckverbinder, die zum Leitungstyp passen. Leitungstypen, Steckverbinder und sinnvolle Kombinationen pflegst du unter <a href="/einstellungen/leitungen" class="underline">Einstellungen › Leitungen</a>. Bleibt der Produktname leer, wird er aus den Angaben gebildet.</p>
        <?php if ($cableSettings->types === []): ?>
            <p class="mt-3 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-800">Es sind noch keine Leitungstypen angelegt.</p>
        <?php endif; ?>
        <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="cable_type_id" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Leitungstyp *</label>
                <select id="cable_type_id" name="cable_type_id" class="<?= $cableInput ?>">
                    <option value="">Bitte wählen…</option>
                    <?php foreach ($cableSettings->types as $cableTypeOption): ?>
                        <option value="<?= e($cableTypeOption->id) ?>" <?= $cableTypeSelected === $cableTypeOption->id ? 'selected' : '' ?>><?= e($cableTypeOption->name) ?><?= $cableTypeOption->requiresInspection() ? ' (prüfpflichtig)' : '' ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $cableErr('cable_type_id') ?>
            </div>
            <div>
                <label for="cable_length" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Länge in m *</label>
                <input type="text" inputmode="decimal" id="cable_length" name="cable_length" value="<?= e($cableLength) ?>" placeholder="z. B. 10 oder 2,5" class="<?= $cableInput ?> max-w-[10rem]">
                <?= $cableErr('cable_length') ?>
            </div>
            <?php foreach (['cable_connector_a' => [$cableConnectorA, 'Steckverbinder Seite A *'], 'cable_connector_b' => [$cableConnectorB, 'Steckverbinder Seite B *']] as $cableField => [$cableSelected, $cableLabel]): ?>
                <div>
                    <label for="<?= $cableField ?>" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e($cableLabel) ?></label>
                    <select id="<?= $cableField ?>" name="<?= $cableField ?>" data-cable-connector class="<?= $cableInput ?>">
                        <option value="">Bitte wählen…</option>
                        <?php foreach ($cableSettings->connectors as $connectorOption): ?>
                            <option value="<?= e($connectorOption->id) ?>" <?= $cableSelected === $connectorOption->id ? 'selected' : '' ?>><?= e($connectorOption->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $cableErr($cableField) ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
            $cableTypeIsMulticore = false;
            foreach ($cableSettings->types as $cableTypeOption) {
                $cableTypeIsMulticore = $cableTypeIsMulticore || ($cableTypeOption->id === $cableTypeSelected && $cableTypeOption->isAnalogMulticore);
            }
        ?>
        <?= \App\Infrastructure\Http\View::render('cables/_multicore_fields', [
            'multicore' => $cable?->cable->multicore,
            'old' => $old,
            'errors' => $errors,
            'visible' => $cableTypeIsMulticore,
        ]) ?>
    </div>
    <?php endif; ?>

    <!-- Digitale Stagebox (Migration 152): erscheint bei Kategorie "Digitale Stagebox" -->
    <?php if ($digitalStageboxCategoryId !== null && $digitalStageboxSettings !== null): ?>
    <?php
        $sbSaved = $digitalStagebox?->stagebox;
        $sbProtocol = $val('stagebox_protocol_id', $sbSaved?->protocolId);
        $sbCount = fn (string $field, ?int $saved) => (string) (array_key_exists($field, $old) ? ($old[$field] ?? '') : ($saved !== null ? (string) $saved : ''));
        $sbErr = fn (string $key) => isset($errors[$key]) ? '<p class="mt-1 text-xs text-red-600 dark:text-red-400">' . e($errors[$key]) . '</p>' : '';
        $sbInput = fn (string $key) => 'mt-1 w-full rounded-md border ' . (isset($errors[$key]) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700') . ' px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500';
        $sbGroups = [
            'inputs' => ['Analoge Eingänge', 'Anzahl je Buchsenart – XLR und Kombibuchsen lassen sich beliebig kombinieren.', [
                'stagebox_inputs_xlr' => ['XLR', $sbSaved?->inputsXlr],
                'stagebox_inputs_combo' => ['Kombibuchse (XLR/Klinke)', $sbSaved?->inputsCombo],
            ]],
            'outputs' => ['Ausgänge', 'Anzahl je Ausgangsart – analoge und AES/EBU-Ausgänge lassen sich beliebig kombinieren.', [
                'stagebox_outputs_analog' => ['Analog', $sbSaved?->outputsAnalog],
                'stagebox_outputs_aes' => ['AES/EBU', $sbSaved?->outputsAes],
            ]],
        ];
    ?>
    <div id="digital_stagebox_section" class="rounded-md border border-emerald-300 bg-emerald-50/40 p-4 dark:border-emerald-700 dark:bg-emerald-950/20 <?= $isDigitalStagebox ? '' : 'hidden' ?>"
         data-digital-stagebox-category="<?= e($digitalStageboxCategoryId) ?>">
        <input type="hidden" name="digital_stagebox_section" value="1">
        <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">Digitale Stagebox</p>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Digitales Protokoll sowie Anzahl der Ein- und Ausgänge erfassen. Leere Felder zählen als 0. Digitale Protokolle pflegst du unter <a href="/einstellungen/digitale-protokolle" class="underline">Einstellungen › Digitale Protokolle</a>.</p>
        <?php if ($digitalStageboxSettings->protocols === []): ?>
            <p class="mt-3 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-800">Es sind noch keine digitalen Protokolle angelegt.</p>
        <?php endif; ?>
        <div class="mt-4 max-w-sm">
            <label for="stagebox_protocol_id" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Digitales Protokoll *</label>
            <select id="stagebox_protocol_id" name="stagebox_protocol_id" class="<?= $sbInput('stagebox_protocol_id') ?>">
                <option value="">Bitte wählen…</option>
                <?php foreach ($digitalStageboxSettings->protocols as $protocolOption): ?>
                    <option value="<?= e($protocolOption->id) ?>" <?= $sbProtocol === $protocolOption->id ? 'selected' : '' ?>><?= e($protocolOption->name) ?></option>
                <?php endforeach; ?>
            </select>
            <?= $sbErr('stagebox_protocol_id') ?>
        </div>
        <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
            <?php foreach ($sbGroups as $sbGroupKey => [$sbLegend, $sbHint, $sbFields]): ?>
                <fieldset data-stagebox-group="<?= e($sbGroupKey) ?>">
                    <legend class="text-xs font-semibold text-slate-700 dark:text-slate-300"><?= e($sbLegend) ?> <span class="font-normal text-slate-500 dark:text-slate-400">· gesamt <span data-stagebox-total>0</span></span></legend>
                    <p class="mt-0.5 text-xs text-slate-400 dark:text-slate-500"><?= e($sbHint) ?></p>
                    <div class="mt-2 grid grid-cols-2 gap-3">
                        <?php foreach ($sbFields as $sbField => [$sbLabel, $sbSavedCount]): ?>
                            <div>
                                <label for="<?= $sbField ?>" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e($sbLabel) ?></label>
                                <input type="number" min="0" max="<?= \App\Domain\DigitalStagebox\ArticleDigitalStagebox::MAX_PER_TYPE ?>" step="1" inputmode="numeric" placeholder="0"
                                       id="<?= $sbField ?>" name="<?= $sbField ?>" value="<?= e($sbCount($sbField, $sbSavedCount)) ?>" data-stagebox-count
                                       class="<?= $sbInput($sbField) ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php foreach (array_keys($sbFields) as $sbField): ?><?= $sbErr($sbField) ?><?php endforeach; ?>
                </fieldset>
            <?php endforeach; ?>
        </div>
    </div>
    <script>
        (function () {
            var section = document.getElementById('digital_stagebox_section');
            var category = document.getElementById('category_id');
            if (!section) { return; }
            var stageboxCategory = section.getAttribute('data-digital-stagebox-category');
            function syncVisibility() {
                section.classList.toggle('hidden', !(category && stageboxCategory && category.value === stageboxCategory));
            }
            function syncTotals() {
                section.querySelectorAll('[data-stagebox-group]').forEach(function (group) {
                    var total = 0;
                    group.querySelectorAll('[data-stagebox-count]').forEach(function (input) {
                        var value = parseInt(input.value, 10);
                        if (!isNaN(value) && value > 0) { total += value; }
                    });
                    group.querySelector('[data-stagebox-total]').textContent = total;
                });
            }
            if (category) { category.addEventListener('change', syncVisibility); }
            section.addEventListener('input', syncTotals);
            syncVisibility();
            syncTotals();
        })();
    </script>
    <?php endif; ?>

    <!-- Tonmischpult (Migration 154): erscheint bei Kategorie "Tonmischpult" -->
    <?php if ($mixingConsoleCategoryId !== null && $mixingConsoleFormData !== null): ?>
    <div id="mixing_console_section" class="rounded-md border border-violet-300 bg-violet-50/40 p-4 dark:border-violet-700 dark:bg-violet-950/20 <?= $isMixingConsole ? '' : 'hidden' ?>"
         data-mixing-console-category="<?= e($mixingConsoleCategoryId) ?>">
        <input type="hidden" name="mixing_console_section" value="1">
        <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">Tonmischpult</p>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Analoges oder digitales Pult wählen und die Ausstattung erfassen. Leere Anzahl-Felder zählen als 0, leere Zeilen werden ignoriert.</p>
        <div class="mt-4">
            <?= \App\Infrastructure\Http\View::render('mixing-consoles/_fields', [
                'console' => $mixingConsole?->console,
                'old' => ($old['mixing_console'] ?? null) instanceof \App\Application\MixingConsole\MixingConsoleInput ? $old['mixing_console'] : null,
                'formData' => $mixingConsoleFormData,
                'manufacturerId' => $val('manufacturer_id', $article?->manufacturerId),
                'errors' => $errors,
            ]) ?>
        </div>
    </div>
    <?php endif; ?>

    <div id="is_19_inch_fields" class="grid grid-cols-1 gap-4 sm:grid-cols-3 <?= $is19Inch ? '' : 'hidden' ?>">
        <fieldset>
            <legend class="block text-xs font-medium text-slate-600 dark:text-slate-400">Einbaubreite</legend>
            <div class="mt-2 flex flex-wrap gap-4">
                <?php foreach (\App\Domain\Rack\RackWidth::cases() as $rackWidthOption): ?>
                    <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                        <input type="radio" name="rack_width" value="<?= e($rackWidthOption->value) ?>" <?= $rackWidthValue === $rackWidthOption->value ? 'checked' : '' ?>>
                        <?= e($rackWidthOption->label()) ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">9,5-Zoll-Geräte passen in 9,5-Zoll-Racks oder zu zweit nebeneinander in ein 19-Zoll-Rack.</p>
        </fieldset>
        <div>
            <label for="height_units" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('articles.form.height_units')) ?></label>
            <input type="number" step="1" min="1" id="height_units" name="height_units" placeholder="z. B. 3"
                   value="<?= e($val('height_units', $article?->heightUnits !== null ? (string) $article->heightUnits : null)) ?>"
                   class="mt-1 w-full max-w-[10rem] rounded-md border <?= isset($errors['heightUnits']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
            <?php if (isset($errors['heightUnits'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['heightUnits']) ?></p><?php endif; ?>
        </div>
        <div>
            <label for="install_depth_cm" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('articles.form.install_depth_cm')) ?></label>
            <input type="number" step="0.1" min="0" id="install_depth_cm" name="install_depth_cm" placeholder="z. B. 55.5"
                   value="<?= e($val('install_depth_cm', $article?->installDepthCm)) ?>"
                   class="mt-1 w-full max-w-[10rem] rounded-md border <?= isset($errors['installDepthCm']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
            <?php if (isset($errors['installDepthCm'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['installDepthCm']) ?></p><?php endif; ?>
        </div>
    </div>

    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div>
            <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                <input type="checkbox" name="has_firmware" value="1" <?= $hasFirmware ? 'checked' : '' ?>>
                <?= e(t('articles.form.has_firmware_checkbox')) ?>
            </label>
            <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">
                <?= e(t('articles.form.has_firmware_hint')) ?>
            </p>
        </div>

        <?php if (!$isBundle): ?>
        <div id="input_power_section" class="<?= $isCable || $isPowerDistributor ? 'hidden' : '' ?>" data-cable-category="<?= e($cableCategoryId) ?>" data-power-distributor-category="<?= e((string) $powerDistributorCategoryId) ?>">
            <input type="hidden" name="input_power_section" value="1">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="input_power_w" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Spitzenleistung (W)</label>
                    <input type="number" min="0" max="500000" step="1" id="input_power_w" name="input_power_w" value="<?= e($inputPowerValue) ?>" placeholder="z. B. 1200"
                           class="mt-1 w-full rounded-md border <?= isset($errors['inputPower']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
                </div>
                <div>
                    <label for="avg_power_w" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Durchschnittliche Leistung (W)</label>
                    <input type="number" min="0" max="500000" step="1" id="avg_power_w" name="avg_power_w" value="<?= e($avgPowerValue) ?>" placeholder="z. B. 400"
                           class="mt-1 w-full rounded-md border <?= isset($errors['averagePower']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
                </div>
            </div>
            <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">
                Spitzenleistung = maximale Leistungsaufnahme laut Typenschild. Ist eine durchschnittliche Leistung angegeben, wird nur diese ausgewiesen und der Stromplanung von Veranstaltungen (Last je Phase) zugrunde gelegt – sonst die Spitzenleistung. Leer lassen, wenn unbekannt.
            </p>
        </div>
        <script>
            (function () {
                var section = document.getElementById('input_power_section');
                var category = document.getElementById('category_id');
                if (!section || !category) { return; }
                var hidden = [section.getAttribute('data-cable-category'), section.getAttribute('data-power-distributor-category')].filter(Boolean);
                function sync() { section.classList.toggle('hidden', hidden.indexOf(category.value) !== -1); }
                category.addEventListener('change', sync);
                sync();
            })();
        </script>
        <?php endif; ?>

        <div id="network_section" class="<?= $isCable ? 'hidden' : '' ?>" data-cable-category="<?= e($cableCategoryId) ?>">
            <input type="hidden" name="network_section" value="1">
            <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                <input type="checkbox" id="has_network_interface" name="has_network_interface" value="1" <?= $hasNetworkInterface ? 'checked' : '' ?>>
                Netzwerkschnittstelle
            </label>
            <label id="requires_dhcp_label" class="mt-1 ml-6 flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300 <?= $hasNetworkInterface ? '' : 'hidden' ?>">
                <input type="checkbox" name="requires_dhcp" value="1" <?= $requiresDhcp ? 'checked' : '' ?>>
                benötigt zwingend einen DHCP-Server
            </label>
            <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">
                Beim Anlegen von Inventarnummern werden dann IP- und MAC-Adresse erfasst (Netzwerke unter Einstellungen › Netzwerke).
                IP-basierte Audioprotokolle (z. B. Dante) von Stageboxen und Mischpulten bekommen automatisch eigene Adressen.
            </p>
        </div>
        <script>
            (function () {
                var section = document.getElementById('network_section');
                var category = document.getElementById('category_id');
                var checkbox = document.getElementById('has_network_interface');
                var dhcp = document.getElementById('requires_dhcp_label');
                if (!section) { return; }
                var cableCategory = section.getAttribute('data-cable-category');
                function sync() {
                    section.classList.toggle('hidden', !!(category && cableCategory && category.value === cableCategory));
                    dhcp.classList.toggle('hidden', !checkbox.checked);
                }
                if (category) { category.addEventListener('change', sync); }
                checkbox.addEventListener('change', sync);
                sync();
            })();
        </script>

        <div>
            <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                <input type="checkbox" name="is_billable" value="1" <?= $isBillable ? 'checked' : '' ?>>
                <?= e(t('articles.form.billable_checkbox')) ?>
            </label>
            <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">
                <?= e(t('articles.form.billable_hint')) ?>
            </p>
        </div>

        <div>
            <label for="daily_rental_price" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('articles.form.daily_rental_price')) ?></label>
            <input type="number" step="0.01" min="0" id="daily_rental_price" name="daily_rental_price" placeholder="z. B. 49.90"
                   value="<?= e($val('daily_rental_price', $article?->dailyRentalPrice)) ?>"
                   class="mt-1 w-full rounded-md border <?= isset($errors['dailyRentalPrice']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
            <?php if (isset($errors['dailyRentalPrice'])): ?>
                <p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['dailyRentalPrice']) ?></p>
            <?php else: ?>
                <p class="mt-1 text-xs text-slate-400 dark:text-slate-500"><?= e(t('articles.form.daily_rental_price_hint')) ?></p>
            <?php endif; ?>
        </div>
        <div>
            <label for="dry_hire_daily_price" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Dry-Hire-Tagesmietsatz <span class="font-normal text-slate-400">(optional)</span></label>
            <input type="hidden" name="dry_hire_section" value="1">
            <input type="number" step="0.01" min="0" id="dry_hire_daily_price" name="dry_hire_daily_price" placeholder="z. B. 39.90"
                   value="<?= e((string) ($old['dry_hire_daily_price'] ?? \App\Infrastructure\Http\DryHireLookup::articlePrice($article?->id ?? ($old['duplicate_of'] ?? null)) ?? '')) ?>"
                   class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
            <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">Preis je Tag für Dry-Hire-Kunden; Staffel unter <a href="/einstellungen/dry-hire-staffel" class="underline">Dry-Hire-Staffel</a>. Leer = normaler Preis (mit Hinweis im Dokument).</p>
        </div>
    </div>

    <?php
        // Vermietung: "nicht einzeln vermietbar" und Bundle (Migration 107).
        // Ein Bundle ist ein eigener Artikel mit eigenem Tagesmietsatz, dessen
        // Bestandteile beim Vermieten automatisch mit eingeplant werden.
    ?>
    <div class="space-y-4 border-t border-slate-100 pt-4 dark:border-slate-800">
        <h2 class="text-sm font-medium text-slate-700 dark:text-slate-300"><?= e(t('articles.form.rental_section')) ?></h2>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                    <input type="checkbox" name="not_rentable_individually" value="1" <?= $notRentableIndividually ? 'checked' : '' ?>>
                    <?= e(t('articles.form.not_rentable_individually')) ?>
                </label>
                <p class="mt-1 text-xs text-slate-400 dark:text-slate-500"><?= e(t('articles.form.not_rentable_individually_hint')) ?></p>
            </div>
        </div>

    </div>

    <div>
        <label for="description" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('articles.form.description')) ?></label>
        <textarea id="description" name="description" rows="4"
                  class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700"
        ><?= e($val('description', $article?->description)) ?></textarea>
    </div>

    <div>
        <label for="document_short_text" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('articles.form.document_short_text')) ?></label>
        <input type="text" id="document_short_text" name="document_short_text" maxlength="500"
               value="<?= e((string) $val('document_short_text', $article?->documentShortText)) ?>"
               placeholder="<?= e(t('articles.form.document_short_text_placeholder')) ?>"
               class="mt-1 w-full rounded-md border <?= isset($errors['documentShortText']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
        <?php if (isset($errors['documentShortText'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['documentShortText']) ?></p><?php endif; ?>
        <p class="mt-1 text-xs text-slate-400 dark:text-slate-500"><?= e(t('articles.form.document_short_text_hint')) ?></p>
    </div>

    <div class="form-actions flex items-center gap-3 border-t border-slate-100 pt-4 dark:border-slate-800">
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">
            <?= e(t('common.save')) ?>
        </button>
        <a href="<?= $article !== null ? '/artikel/' . e($article->id) : '/artikel' ?>" class="text-sm text-slate-500 hover:underline dark:text-slate-400"><?= e(t('common.cancel')) ?></a>
    </div>
</form>

<?php if ($editingId !== null): ?>
    <p class="mt-4 max-w-2xl text-xs text-slate-400 dark:text-slate-500">
        <?= e(t('articles.form.images_hint')) ?>
    </p>
<?php endif; ?>

<script>
    (function () {
        var checkbox = document.getElementById('is_19_inch');
        var fields = document.getElementById('is_19_inch_fields');

        function sync() {
            fields.classList.toggle('hidden', !checkbox.checked);
        }

        checkbox.addEventListener('change', sync);
        sync();
    })();

    (function () {
        // Inspections (migration 190): power distributors always need the
        // electrical inspection (protection class I by default); the protection
        // class is shown as soon as an inspection type is assigned.
        var boxes = document.querySelectorAll('[data-inspection-type]');
        var electrical = document.querySelector('[data-inspection-type][data-electrical]');
        var hint = document.querySelector('[data-electrical-forced-hint]');
        var field = document.getElementById('protection_class_field');
        var protectionClass = document.getElementById('protection_class');
        var category = document.getElementById('category_id');
        var distributorSection = document.getElementById('power_distributor_section');
        var distributorCategory = distributorSection ? distributorSection.getAttribute('data-power-distributor-category') : '';

        function sync() {
            var isDistributor = !!distributorCategory && category && category.value === distributorCategory;
            if (electrical && isDistributor) {
                electrical.checked = true;
                if (protectionClass && !protectionClass.value) { protectionClass.value = 'I'; }
            }
            if (electrical) {
                electrical.onclick = isDistributor ? function () { return false; } : null;
            }
            if (hint) { hint.classList.toggle('hidden', !isDistributor); }
            if (distributorSection) { distributorSection.classList.toggle('hidden', !isDistributor); }
            var any = isDistributor;
            boxes.forEach(function (box) { any = any || box.checked; });
            field.classList.toggle('hidden', !any);
        }

        boxes.forEach(function (box) { box.addEventListener('change', sync); });
        if (category) { category.addEventListener('change', sync); }
        sync();
    })();
</script>
<script src="/assets/js/power-distributor-fields.js"></script>
<script src="/assets/js/cable-fields.js"></script>
<script src="/assets/js/mixing-console-fields.js"></script>
