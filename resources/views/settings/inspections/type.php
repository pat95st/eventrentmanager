<?php
/** @var \App\Domain\Inspection\InspectionType $type */
/** @var \App\Domain\Inspection\InspectionRegulation[] $regulations */
/** @var \App\Domain\Inspection\InspectionRight[] $rights */
/** @var string $editFieldId */

use App\Domain\Inspection\InspectionFieldType;
use App\Infrastructure\Http\Csrf;
use function App\Infrastructure\Http\e;

$csrf = e(Csrf::token());
?>
<div class="mb-6">
    <a href="/einstellungen/pruefungen" class="text-sm text-slate-500 hover:underline dark:text-slate-400">&larr; Alle Prüfungstypen</a>
    <h1 class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100"><?= e($type->name) ?></h1>
    <?php if (!$type->isActive): ?><p class="text-sm text-amber-700 dark:text-amber-400">Dieser Prüfungstyp ist deaktiviert.</p><?php endif; ?>
</div>

<section class="mb-6 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
    <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Einstellungen</h2>
    <form method="post" action="/einstellungen/pruefungen/typen/<?= e($type->id) ?>">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <?php $formType = $type; require __DIR__ . '/_type_fields.php'; ?>
        <div class="mt-4 flex flex-wrap items-center justify-end gap-3 border-t border-slate-100 pt-3 dark:border-slate-800">
            <button type="submit" class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700">Speichern</button>
        </div>
    </form>
    <?php if ($type->systemKey === null): ?>
        <form method="post" action="/einstellungen/pruefungen/typen/<?= e($type->id) ?>/loeschen" class="mt-2 text-right" data-confirm-key="inspections.config.delete" data-confirm="Prüfungstyp „<?= e($type->name) ?>“ löschen? Wird er bereits verwendet, wird er nur deaktiviert." data-confirm-style="danger">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <button type="submit" class="text-xs font-medium text-red-600 hover:underline dark:text-red-400">Prüfungstyp löschen</button>
        </form>
    <?php endif; ?>
</section>

<section id="pruefwerte" class="space-y-3">
    <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300">Prüfwerte</h2>
    <p class="text-xs text-slate-500 dark:text-slate-400">Diese Werte werden bei jeder Prüfung erfasst. Bereits erfasste Prüfungen behalten Bezeichnung, Einheit und Grenzwerte aus dem Zeitpunkt der Prüfung.</p>
    <?php foreach ($type->fields as $field): ?>
        <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 <?= $field->isActive ? '' : 'opacity-70' ?>">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <p class="text-sm font-medium text-slate-800 dark:text-slate-200"><?= e($field->label) ?><?= $field->isRequired ? ' *' : '' ?><?= $field->isActive ? '' : ' (deaktiviert)' ?></p>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        <?= e($field->fieldType->label()) ?><?php if ($field->fieldType === InspectionFieldType::Number && $field->unit !== null): ?> in <?= e($field->unit) ?><?php endif; ?>
                        <?php if ($field->limitsDescription() !== ''): ?> · <?= e($field->limitsDescription()) ?><?php endif; ?>
                        <?php if ($field->protectionClasses !== []): ?> · nur <?= e(implode('/', array_map(static fn ($c) => 'SK ' . $c->value, $field->protectionClasses))) ?><?php endif; ?>
                    </p>
                </div>
                <div class="flex items-center gap-3 text-xs">
                    <a href="?wert=<?= e($field->id) ?>#wert-<?= e($field->id) ?>" class="font-medium text-brand-700 hover:underline dark:text-brand-400">Bearbeiten</a>
                    <form method="post" action="/einstellungen/pruefungen/typen/<?= e($type->id) ?>/werte/<?= e($field->id) ?>/loeschen" data-confirm-key="inspections.config.delete" data-confirm="Prüfwert „<?= e($field->label) ?>“ löschen? Wurde er bereits erfasst, wird er nur deaktiviert." data-confirm-style="danger">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <button type="submit" class="font-medium text-red-600 hover:underline dark:text-red-400">Löschen</button>
                    </form>
                </div>
            </div>
            <?php if ($editFieldId === $field->id): ?>
                <div id="wert-<?= e($field->id) ?>" class="mt-3 border-t border-slate-100 pt-3 dark:border-slate-800">
                    <?php $formField = $field; require __DIR__ . '/_field_form.php'; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <div class="rounded-lg border border-dashed border-slate-300 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
        <h3 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Neuer Prüfwert</h3>
        <?php $formField = null; require __DIR__ . '/_field_form.php'; ?>
    </div>
</section>

<script>
    document.querySelectorAll('[data-field-form]').forEach(function (form) {
        var select = form.querySelector('[data-field-type]');
        function sync() {
            form.querySelectorAll('[data-only]').forEach(function (el) {
                el.classList.toggle('hidden', el.getAttribute('data-only') !== select.value);
            });
        }
        select.addEventListener('change', sync);
        sync();
    });
</script>
