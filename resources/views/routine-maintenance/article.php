<?php
/**
 * Routine maintenance of an article (migration 208): named hour counters and
 * assigned templates with article specific thresholds.
 *
 * @var \App\Domain\Article\Article $article
 * @var \App\Domain\RoutineMaintenance\HourCounter[] $counters
 * @var \App\Domain\RoutineMaintenance\RoutineMaintenanceTemplate[] $templates
 * @var array<string, \App\Domain\RoutineMaintenance\RoutineMaintenanceAssignment> $assignments template id => assignment
 * @var \App\Domain\InventoryNumber\InventoryNumber[] $units
 */

use App\Domain\RoutineMaintenance\Thresholds;
use App\Infrastructure\Http\Csrf;
use function App\Infrastructure\Http\e;

$csrf = e(Csrf::token());
$small = 'w-24 rounded-md border border-slate-300 px-2 py-1 text-sm dark:border-slate-700 dark:bg-slate-900';
?>
<div class="mb-6">
    <a href="/artikel/<?= e($article->id) ?>" class="text-sm text-slate-500 hover:underline dark:text-slate-400">&larr; <?= e($article->name) ?></a>
    <h1 class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100">Routine-Wartungen</h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">Stundenzähler, die bei der Rückgabe abgelesen werden, und die Wartungen, die für alle Exemplare dieses Artikels gelten. Exemplare ohne ablesbaren Zähler werden auf ihrer Seite mit einem Ersatzauslöser versehen.</p>
</div>

<section class="mb-6 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
    <h2 class="mb-1 text-sm font-semibold text-slate-700 dark:text-slate-300">Stundenzähler</h2>
    <p class="mb-3 text-xs text-slate-500 dark:text-slate-400">Z. B. „Lampe“ und „Gerät“ bei einem Moving Head. Ein Pflicht-Zähler muss bei jeder Rückgabe eingetragen werden.</p>
    <?php if ($counters !== []): ?>
        <ul class="mb-3 divide-y divide-slate-100 dark:divide-slate-800">
            <?php foreach ($counters as $counter): ?>
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <form method="post" action="/artikel/<?= e($article->id) ?>/routine-wartungen/zaehler/<?= e($counter->id) ?>" class="flex flex-wrap items-center gap-3">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <input name="name" required maxlength="100" value="<?= e($counter->name) ?>" class="w-48 rounded-md border border-slate-300 px-2 py-1 text-sm dark:border-slate-700 dark:bg-slate-900">
                        <label class="flex items-center gap-1.5 text-sm text-slate-700 dark:text-slate-300"><input type="checkbox" name="required_on_return" value="1" <?= $counter->requiredOnReturn ? 'checked' : '' ?>> Pflicht bei Rückgabe</label>
                        <button type="submit" class="text-xs font-medium text-brand-700 hover:underline dark:text-brand-400">Speichern</button>
                    </form>
                    <form method="post" action="/artikel/<?= e($article->id) ?>/routine-wartungen/zaehler/<?= e($counter->id) ?>/loeschen" data-confirm-key="routine_maintenance.delete" data-confirm="Zähler „<?= e($counter->name) ?>“ inklusive aller erfassten Zählerstände löschen?" data-confirm-style="danger">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <button type="submit" class="text-xs font-medium text-red-600 hover:underline dark:text-red-400">Löschen</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <form method="post" action="/artikel/<?= e($article->id) ?>/routine-wartungen/zaehler" class="flex flex-wrap items-center gap-3 border-t border-dashed border-slate-200 pt-3 dark:border-slate-700">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input name="name" required maxlength="100" placeholder="Neuer Zähler, z. B. Lampe" class="w-48 rounded-md border border-slate-300 px-2 py-1 text-sm dark:border-slate-700 dark:bg-slate-900">
        <label class="flex items-center gap-1.5 text-sm text-slate-700 dark:text-slate-300"><input type="checkbox" name="required_on_return" value="1"> Pflicht bei Rückgabe</label>
        <button type="submit" class="rounded-md bg-brand-600 px-3 py-1 text-sm font-medium text-white hover:bg-brand-700">Zähler anlegen</button>
    </form>
</section>

<section class="mb-6 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
    <h2 class="mb-1 text-sm font-semibold text-slate-700 dark:text-slate-300">Zugeordnete Wartungen</h2>
    <p class="mb-3 text-xs text-slate-500 dark:text-slate-400">Leere Felder übernehmen den Wert der Vorlage. Vorlagen werden unter <a href="/einstellungen/routine-wartungen" class="underline">Einstellungen › Routine-Wartungen</a> gepflegt. Gezählt wird ab der Zuordnung; eine frühere Wartung lässt sich je Exemplar nachtragen.</p>
    <?php if ($templates === []): ?>
        <p class="text-sm text-slate-500 dark:text-slate-400">Noch keine Routine-Wartungen angelegt.</p>
    <?php else: ?>
        <form method="post" action="/artikel/<?= e($article->id) ?>/routine-wartungen">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="space-y-3">
                <?php foreach ($templates as $template): ?>
                    <?php
                    $assignment = $assignments[$template->id] ?? null;
                    if (!$template->isActive && $assignment === null) {
                        continue;
                    }
                    $override = $assignment?->override;
                    ?>
                    <div class="rounded-md border border-slate-200 p-3 dark:border-slate-700">
                        <label class="flex items-center gap-2 text-sm font-medium text-slate-800 dark:text-slate-200">
                            <input type="checkbox" name="template_ids[]" value="<?= e($template->id) ?>" <?= $assignment !== null ? 'checked' : '' ?>>
                            <?= e($template->name) ?><?= $template->isActive ? '' : ' (deaktiviert)' ?>
                            <span class="text-xs font-normal text-slate-500 dark:text-slate-400">Vorlage: nach <?= e($template->thresholds->describe()) ?></span>
                        </label>
                        <div class="mt-2 flex flex-wrap items-center gap-3 pl-6 text-xs text-slate-600 dark:text-slate-400">
                            <label class="flex items-center gap-1">Stunden
                                <input type="number" min="1" max="100000" step="0.1" name="interval_hours[<?= e($template->id) ?>]" value="<?= e($override?->hours !== null ? (string) $override->hours : '') ?>" placeholder="<?= e($template->thresholds->hours !== null ? Thresholds::formatHours($template->thresholds->hours) : '–') ?>" class="<?= $small ?>">
                            </label>
                            <label class="flex items-center gap-1">Zähler
                                <select name="counter_id[<?= e($template->id) ?>]" class="rounded-md border border-slate-300 px-1.5 py-1 text-sm dark:border-slate-700 dark:bg-slate-900">
                                    <option value="">–</option>
                                    <?php foreach ($counters as $counter): ?>
                                        <option value="<?= e($counter->id) ?>" <?= ($assignment?->counterId ?? ($counters !== [] && count($counters) === 1 ? $counters[0]->id : null)) === $counter->id ? 'selected' : '' ?>><?= e($counter->name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="flex items-center gap-1">Vermietungen
                                <input type="number" min="1" max="100000" name="interval_rentals[<?= e($template->id) ?>]" value="<?= e($override?->rentals !== null ? (string) $override->rentals : '') ?>" placeholder="<?= e($template->thresholds->rentals !== null ? (string) $template->thresholds->rentals : '–') ?>" class="<?= $small ?>">
                            </label>
                            <label class="flex items-center gap-1">Monate
                                <input type="number" min="1" max="240" name="interval_months[<?= e($template->id) ?>]" value="<?= e($override?->months !== null ? (string) $override->months : '') ?>" placeholder="<?= e($template->thresholds->months !== null ? (string) $template->thresholds->months : '–') ?>" class="<?= $small ?>">
                            </label>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="mt-4 text-right">
                <button type="submit" class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700">Zuordnung speichern</button>
            </div>
        </form>
    <?php endif; ?>
</section>

<?php if ($assignments !== [] && $units !== []): ?>
    <section class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">Exemplare</h2>
        <div class="flex flex-wrap gap-2">
            <?php foreach ($units as $unit): ?>
                <a href="/inventurnummern/<?= e($unit->id) ?>/routine-wartungen" class="rounded-md border border-slate-200 px-2 py-1 font-mono text-xs text-brand-700 hover:bg-slate-50 dark:border-slate-700 dark:text-brand-400 dark:hover:bg-slate-800"><?= e($unit->number) ?></a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
