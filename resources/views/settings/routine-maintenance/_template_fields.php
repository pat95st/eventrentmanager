<?php
/**
 * Form fields of a routine maintenance template (new or edit).
 *
 * @var \App\Domain\RoutineMaintenance\RoutineMaintenanceTemplate|null $formTemplate
 */

use App\Domain\Rma\RmaKind;
use App\Domain\RoutineMaintenance\DuePolicy;
use function App\Infrastructure\Http\e;

$input = 'mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-900';
$label = 'block text-xs font-medium text-slate-600 dark:text-slate-400';
$check = 'flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300';
$t = $formTemplate;
$hours = $t?->thresholds->hours;
?>
<div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
    <div class="sm:col-span-2">
        <label class="<?= $label ?>">Name *</label>
        <input name="name" required maxlength="150" value="<?= e($t?->name ?? '') ?>" placeholder="z. B. Lampenwechsel oder Nebelmaschine reinigen" class="<?= $input ?>">
    </div>
</div>

<fieldset class="mt-4">
    <legend class="<?= $label ?>">Auslöser – fällig, sobald der erste erreicht ist (mindestens einer)</legend>
    <div class="mt-1 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div>
            <label class="<?= $label ?>">Betriebsstunden</label>
            <input name="interval_hours" type="number" min="1" max="100000" step="0.1" value="<?= e($hours !== null ? (string) $hours : '') ?>" placeholder="z. B. 500" class="<?= $input ?>">
            <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">Braucht am Artikel einen Stundenzähler.</p>
        </div>
        <div>
            <label class="<?= $label ?>">Vermietungen</label>
            <input name="interval_rentals" type="number" min="1" max="100000" value="<?= e($t?->thresholds->rentals !== null ? (string) $t->thresholds->rentals : '') ?>" placeholder="z. B. 50" class="<?= $input ?>">
            <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">Jede Rückgabe aus einer Vermietung zählt.</p>
        </div>
        <div>
            <label class="<?= $label ?>">Monate</label>
            <input name="interval_months" type="number" min="1" max="240" value="<?= e($t?->thresholds->months !== null ? (string) $t->thresholds->months : '') ?>" placeholder="z. B. 6" class="<?= $input ?>">
            <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">Ab der letzten Wartung.</p>
        </div>
    </div>
    <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">Alle Werte sind am Artikel überschreibbar.</p>
</fieldset>

<div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
    <div>
        <label class="<?= $label ?>">Art des RMA-Vorgangs</label>
        <select name="rma_kind" class="<?= $input ?>">
            <?php foreach ([RmaKind::Eigenreparatur, RmaKind::Extern] as $kind): ?>
                <option value="<?= e($kind->value) ?>" <?= ($t?->rmaKind ?? RmaKind::Eigenreparatur) === $kind ? 'selected' : '' ?>><?= e($kind->label()) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="<?= $label ?>">Bei der Ausgabe, wenn fällig</label>
        <select name="on_due" class="<?= $input ?>">
            <?php foreach (DuePolicy::all() as $policy): ?>
                <option value="<?= e($policy->value) ?>" <?= ($t?->onDue ?? DuePolicy::Warn) === $policy ? 'selected' : '' ?>><?= e($policy->label()) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="<?= $label ?>">„Bald fällig“ ab (% eines Auslösers)</label>
        <input name="warn_percent" type="number" min="1" max="100" value="<?= e((string) ($t?->warnPercent ?? 90)) ?>" class="<?= $input ?>">
        <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">100 = keine Vorwarnung.</p>
    </div>
</div>

<div class="mt-4 space-y-2">
    <label class="<?= $check ?>"><input type="checkbox" name="reset_counter" value="1" <?= $t?->resetCounter ? 'checked' : '' ?>> Stundenzähler beim Abschluss der Wartung auf 0 setzen (z. B. Lampenwechsel)</label>
    <?php if ($t !== null): ?>
        <label class="<?= $check ?>"><input type="checkbox" name="is_active" value="1" <?= $t->isActive ? 'checked' : '' ?>> Aktiv</label>
    <?php endif; ?>
</div>

<div class="mt-4">
    <label class="<?= $label ?>">Arbeitsanweisung (wird in die Notizen des RMA-Vorgangs übernommen)</label>
    <textarea name="instructions" rows="3" maxlength="5000" placeholder="z. B. Lampe Osram HTI 470 tauschen, Filter reinigen, Lampenstunden im Menü zurücksetzen" class="<?= $input ?>"><?= e($t?->instructions ?? '') ?></textarea>
</div>
