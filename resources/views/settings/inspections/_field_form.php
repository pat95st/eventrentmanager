<?php
/**
 * Form for one inspection field (new or edit).
 *
 * @var \App\Domain\Inspection\InspectionType $type
 * @var \App\Domain\Inspection\InspectionField|null $formField
 */

use App\Domain\Article\ProtectionClass;
use App\Domain\Inspection\InspectionFieldType;
use App\Infrastructure\Http\Csrf;
use function App\Infrastructure\Http\e;

$f = $formField;
$input = 'mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-900';
$label = 'block text-xs font-medium text-slate-600 dark:text-slate-400';
$check = 'flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300';
$fieldType = $f?->fieldType ?? InspectionFieldType::Number;
$prefix = $f?->id ?? 'neu';
?>
<form method="post" action="/einstellungen/pruefungen/typen/<?= e($type->id) ?>/werte<?= $f !== null ? '/' . e($f->id) : '' ?>" data-field-form>
    <input type="hidden" name="csrf_token" value="<?= e(Csrf::token()) ?>">
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div class="sm:col-span-2">
            <label class="<?= $label ?>">Bezeichnung *</label>
            <input name="label" required maxlength="255" value="<?= e($f?->label ?? '') ?>" placeholder="z. B. Isolationswiderstand" class="<?= $input ?>">
        </div>
        <div>
            <label class="<?= $label ?>">Art</label>
            <select name="field_type" class="<?= $input ?>" data-field-type>
                <?php foreach (InspectionFieldType::all() as $option): ?>
                    <option value="<?= e($option->value) ?>" <?= $fieldType === $option ? 'selected' : '' ?>><?= e($option->label()) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3" data-only="number">
        <div>
            <label class="<?= $label ?>">Einheit</label>
            <input name="unit" maxlength="20" value="<?= e($f?->unit ?? '') ?>" placeholder="z. B. MΩ" class="<?= $input ?>">
        </div>
        <div>
            <label class="<?= $label ?>">Mindestwert</label>
            <input name="min_value" inputmode="decimal" value="<?= e(str_replace('.', ',', $f?->minValue ?? '')) ?>" placeholder="optional" class="<?= $input ?>">
        </div>
        <div>
            <label class="<?= $label ?>">Höchstwert</label>
            <input name="max_value" inputmode="decimal" value="<?= e(str_replace('.', ',', $f?->maxValue ?? '')) ?>" placeholder="optional" class="<?= $input ?>">
        </div>
    </div>
    <details class="mt-3 rounded-md border border-slate-200 p-3 dark:border-slate-700" data-only="number" <?= $f !== null && $f->classLimits !== [] ? 'open' : '' ?>>
        <summary class="cursor-pointer text-xs font-medium text-slate-600 dark:text-slate-400">Grenzwerte je Schutzklasse (ersetzen Mindest-/Höchstwert)</summary>
        <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-3">
            <?php foreach (ProtectionClass::all() as $class): ?>
                <div>
                    <p class="text-xs font-medium text-slate-600 dark:text-slate-400">SK <?= e($class->value) ?></p>
                    <div class="flex gap-2">
                        <input name="class_min[<?= e($class->value) ?>]" inputmode="decimal" value="<?= e(str_replace('.', ',', $f?->classLimits[$class->value]['min'] ?? '')) ?>" placeholder="min." class="<?= $input ?>">
                        <input name="class_max[<?= e($class->value) ?>]" inputmode="decimal" value="<?= e(str_replace('.', ',', $f?->classLimits[$class->value]['max'] ?? '')) ?>" placeholder="max." class="<?= $input ?>">
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </details>

    <div class="mt-3" data-only="boolean">
        <label class="<?= $label ?>">Erwartete Antwort (andere Antwort = Grenzwert verletzt)</label>
        <select name="expected_bool" class="<?= $input ?>" style="max-width:16rem">
            <option value="" <?= $f?->expectedBool === null && $f !== null ? 'selected' : '' ?>>keine</option>
            <option value="1" <?= $f === null || $f->expectedBool === true ? 'selected' : '' ?>>Ja</option>
            <option value="0" <?= $f?->expectedBool === false ? 'selected' : '' ?>>Nein</option>
        </select>
    </div>

    <div class="mt-3 flex flex-wrap items-end gap-4">
        <fieldset>
            <legend class="<?= $label ?>">Nur abfragen bei</legend>
            <div class="mt-1 flex gap-3">
                <?php foreach (ProtectionClass::all() as $class): ?>
                    <label class="<?= $check ?>"><input type="checkbox" name="protection_classes[]" value="<?= e($class->value) ?>" <?= $f === null || $f->protectionClasses === [] || in_array($class, $f->protectionClasses, true) ? 'checked' : '' ?>> SK <?= e($class->value) ?></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <label class="<?= $check ?>"><input type="checkbox" name="is_required" value="1" <?= $f?->isRequired ? 'checked' : '' ?>> Pflichtfeld</label>
        <?php if ($f !== null): ?>
            <label class="<?= $check ?>"><input type="checkbox" name="is_active" value="1" <?= $f->isActive ? 'checked' : '' ?>> Aktiv</label>
        <?php endif; ?>
        <div>
            <label class="<?= $label ?>">Reihenfolge</label>
            <input name="sort_order" type="number" value="<?= e($f !== null ? (string) $f->sortOrder : '') ?>" class="<?= $input ?>" style="width:6rem">
        </div>
        <button type="submit" class="ml-auto rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700"><?= $f !== null ? 'Prüfwert speichern' : 'Prüfwert hinzufügen' ?></button>
    </div>
</form>
