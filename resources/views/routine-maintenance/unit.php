<?php
/**
 * Routine maintenance of a unit (migration 208): state of the rules, counter
 * readings, "no hour meter" with fallback, last maintenance and history.
 *
 * @var \App\Domain\InventoryNumber\InventoryNumber $unit
 * @var ?\App\Domain\Article\Article $article
 * @var \App\Application\RoutineMaintenance\UnitMaintenanceState[] $states
 * @var \App\Domain\RoutineMaintenance\HourCounter[] $allCounters counters of the article
 * @var \App\Domain\RoutineMaintenance\HourCounter[] $counters counters to read (empty without hour meter)
 * @var array<string, ?\App\Domain\RoutineMaintenance\CounterReading> $latest
 * @var \App\Domain\RoutineMaintenance\CounterReading[] $history newest first
 * @var \App\Domain\RoutineMaintenance\UnitMaintenanceSettings $unitSettings
 * @var \App\Domain\RoutineMaintenance\MaintenanceRmaLink[] $rmaLinks
 * @var \App\Domain\RoutineMaintenance\RoutineMaintenanceTemplate[] $templates
 * @var bool $canManage
 */

use App\Domain\RoutineMaintenance\Thresholds;
use App\Infrastructure\Http\Csrf;
use function App\Infrastructure\Http\e;

$csrf = e(Csrf::token());
$base = '/inventurnummern/' . e($unit->id) . '/routine-wartungen';
$input = 'mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-900';
$label = 'block text-xs font-medium text-slate-600 dark:text-slate-400';
$counterNames = [];
foreach ($allCounters as $counter) {
    $counterNames[$counter->id] = $counter->name;
}
$templateNames = [];
foreach ($templates as $template) {
    $templateNames[$template->id] = $template->name;
}
$latestIds = array_map(static fn ($r) => $r?->id, $latest);
$hasHoursRule = array_filter($states, static fn ($s) => $s->assignment->effectiveThresholds($s->template)->hours !== null) !== [];
?>
<div class="mb-6">
    <a href="/inventurnummern/<?= e($unit->id) ?>" class="text-sm text-slate-500 hover:underline dark:text-slate-400">&larr; <?= e($unit->number) ?><?= $article !== null ? ' · ' . e($article->name) : '' ?></a>
    <h1 class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100">Routine-Wartungen <span class="font-mono"><?= e($unit->number) ?></span></h1>
    <?php if ($article !== null && $canManage): ?>
        <p class="text-sm text-slate-500 dark:text-slate-400">Zähler und Wartungen werden <a href="/artikel/<?= e($article->id) ?>/routine-wartungen" class="underline">am Artikel</a> festgelegt.</p>
    <?php endif; ?>
</div>

<section class="mb-6 overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <?php if ($states === []): ?>
        <p class="py-6 text-center text-sm text-slate-500 dark:text-slate-400">Für diesen Artikel sind keine Routine-Wartungen festgelegt.</p>
    <?php else: ?>
        <table class="min-w-full divide-y divide-slate-100 text-sm dark:divide-slate-800">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
                <tr><th class="px-4 py-2">Wartung</th><th class="px-4 py-2">Auslöser</th><th class="px-4 py-2">Seit der letzten Wartung</th><th class="px-4 py-2">Status</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <?php foreach ($states as $state): ?>
                    <tr>
                        <td class="px-4 py-2 text-slate-800 dark:text-slate-200"><?= e($state->template->name) ?></td>
                        <td class="px-4 py-2 text-xs text-slate-600 dark:text-slate-400">
                            <?= e($state->progress->thresholds->describe()) ?>
                            <?php if ($state->counter !== null): ?><br>Zähler „<?= e($state->counter->name) ?>“<?php endif; ?>
                            <?php if ($state->usesFallback): ?><br>Ersatzauslöser (kein Stundenzähler)<?php endif; ?>
                        </td>
                        <td class="px-4 py-2 text-xs text-slate-600 dark:text-slate-400">
                            <?= e($state->progress->describe()) ?>
                            <br><span class="text-slate-400">Beginn: <?= e($state->cycleStart->format('d.m.Y')) ?></span>
                        </td>
                        <td class="px-4 py-2">
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium <?= e($state->status()->badgeClasses()) ?>"><?= e($state->status()->label()) ?></span>
                            <?php if ($state->openRma !== null): ?>
                                <a href="/inventurnummern/<?= e($unit->id) ?>/rma/<?= e($state->openRma->rmaId) ?>/bearbeiten" class="ml-1 text-xs text-brand-700 hover:underline dark:text-brand-400">RMA abschließen</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
    <?php if ($counters !== []): ?>
        <section class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Zählerstand erfassen</h2>
            <form method="post" action="<?= $base ?>/zaehlerstand" class="space-y-3">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <?php foreach ($counters as $counter): ?>
                    <?php $last = $latest[$counter->id] ?? null; ?>
                    <div>
                        <label class="<?= $label ?>"><?= e($counter->name) ?> (h)<?= $last !== null ? ' – zuletzt ' . e(Thresholds::formatHours($last->value)) . ' h am ' . e($last->recordedAt->format('d.m.Y')) : '' ?></label>
                        <div class="flex flex-wrap items-center gap-3">
                            <input name="counter[<?= e($counter->id) ?>]" inputmode="decimal" placeholder="<?= $last !== null ? e(Thresholds::formatHours($last->value)) : 'z. B. 512' ?>" class="<?= $input ?> max-w-[10rem]">
                            <label class="mt-1 flex items-center gap-1.5 text-xs text-slate-600 dark:text-slate-400"><input type="checkbox" name="counter_reset[<?= e($counter->id) ?>]" value="1"> Zähler zurückgesetzt/getauscht</label>
                        </div>
                    </div>
                <?php endforeach; ?>
                <div>
                    <label class="<?= $label ?>">Notiz</label>
                    <input name="note" maxlength="500" placeholder="optional, z. B. Lagercheck" class="<?= $input ?>">
                </div>
                <label class="flex items-center gap-1.5 text-xs text-slate-600 dark:text-slate-400"><input type="checkbox" name="confirm_implausible" value="1"> Wert trotzdem übernehmen, auch wenn mehr Stunden als möglich vergangen sind</label>
                <div class="text-right"><button type="submit" class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700">Erfassen</button></div>
            </form>
        </section>
    <?php endif; ?>

    <?php if ($canManage && ($allCounters !== [] || $hasHoursRule || $unitSettings->noHourMeter)): ?>
        <section class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-1 text-sm font-semibold text-slate-700 dark:text-slate-300">Exemplar ohne Stundenzähler</h2>
            <p class="mb-3 text-xs text-slate-500 dark:text-slate-400">Hat dieses Exemplar keinen ablesbaren Zähler, ersetzt ein Ersatzauslöser die Betriebsstunden aller Wartungen. Bei der Rückgabe wird dann kein Zählerstand abgefragt.</p>
            <form method="post" action="<?= $base ?>/einstellungen" class="space-y-3">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><input type="checkbox" name="no_hour_meter" value="1" <?= $unitSettings->noHourMeter ? 'checked' : '' ?>> Kein Stundenzähler vorhanden</label>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="<?= $label ?>">Ersatz: nach Vermietungen</label>
                        <input name="fallback_rentals" type="number" min="1" max="100000" value="<?= e($unitSettings->fallbackRentals !== null ? (string) $unitSettings->fallbackRentals : '') ?>" class="<?= $input ?>">
                    </div>
                    <div>
                        <label class="<?= $label ?>">Ersatz: nach Monaten</label>
                        <input name="fallback_months" type="number" min="1" max="240" value="<?= e($unitSettings->fallbackMonths !== null ? (string) $unitSettings->fallbackMonths : '') ?>" class="<?= $input ?>">
                    </div>
                </div>
                <div class="text-right"><button type="submit" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Speichern</button></div>
            </form>
        </section>
    <?php endif; ?>

    <?php if ($canManage && $states !== []): ?>
        <section class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-1 text-sm font-semibold text-slate-700 dark:text-slate-300">Letzte Wartung nachtragen</h2>
            <p class="mb-3 text-xs text-slate-500 dark:text-slate-400">Für Exemplare, die schon vor der Zuordnung gewartet wurden: Gezählt wird dann ab diesem Datum bzw. Zählerstand.</p>
            <form method="post" action="<?= $base ?>/letzte-wartung" class="space-y-3">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <div>
                    <label class="<?= $label ?>">Wartung</label>
                    <select name="template_id" class="<?= $input ?>">
                        <?php foreach ($states as $state): ?>
                            <option value="<?= e($state->template->id) ?>"><?= e($state->template->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="<?= $label ?>">Durchgeführt am</label>
                        <input name="date" type="date" required max="<?= e((new DateTimeImmutable('today'))->format('Y-m-d')) ?>" class="<?= $input ?>">
                    </div>
                    <div>
                        <label class="<?= $label ?>">Zählerstand damals (h)</label>
                        <input name="reading" inputmode="decimal" placeholder="optional" class="<?= $input ?>">
                    </div>
                </div>
                <div class="text-right"><button type="submit" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Eintragen</button></div>
            </form>
        </section>
    <?php endif; ?>
</div>

<section class="mb-6 overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <h2 class="px-4 pt-4 text-sm font-semibold text-slate-700 dark:text-slate-300">Zählerstände</h2>
    <?php if ($history === []): ?>
        <p class="px-4 py-4 text-sm text-slate-500 dark:text-slate-400">Noch keine Zählerstände erfasst.</p>
    <?php else: ?>
        <table class="mt-2 min-w-full divide-y divide-slate-100 text-sm dark:divide-slate-800">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
                <tr><th class="px-4 py-2">Datum</th><th class="px-4 py-2">Zähler</th><th class="px-4 py-2 text-right">Stand</th><th class="px-4 py-2">Quelle</th><th class="px-4 py-2">Erfasst von</th><th class="px-4 py-2"></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <?php foreach ($history as $reading): ?>
                    <tr>
                        <td class="px-4 py-2 text-slate-700 dark:text-slate-300"><?= e($reading->recordedAt->format('d.m.Y H:i')) ?></td>
                        <td class="px-4 py-2 text-slate-700 dark:text-slate-300"><?= e($counterNames[$reading->counterId] ?? '?') ?></td>
                        <td class="px-4 py-2 text-right font-mono text-slate-800 dark:text-slate-200"><?= e(Thresholds::formatHours($reading->value)) ?> h</td>
                        <td class="px-4 py-2 text-xs text-slate-600 dark:text-slate-400">
                            <?= e($reading->source->label()) ?>
                            <?php if ($reading->isReset): ?><span class="ml-1 rounded-full bg-amber-50 px-1.5 py-0.5 text-amber-800 ring-1 ring-amber-300 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-700">zurückgesetzt/getauscht</span><?php endif; ?>
                            <?php if ($reading->rentalId !== null): ?><a href="/veranstaltungen/<?= e($reading->rentalId) ?>" class="ml-1 text-brand-700 hover:underline dark:text-brand-400">Veranstaltung</a><?php endif; ?>
                            <?php if ($reading->note !== null): ?><br><?= e($reading->note) ?><?php endif; ?>
                        </td>
                        <td class="px-4 py-2 text-xs text-slate-600 dark:text-slate-400"><?= e($reading->userName ?? '–') ?></td>
                        <td class="px-4 py-2 text-right">
                            <?php if (in_array($reading->id, $latestIds, true)): ?>
                                <form method="post" action="<?= $base ?>/zaehlerstand/<?= e($reading->id) ?>/loeschen" data-confirm-key="routine_maintenance.delete" data-confirm="Diesen Zählerstand löschen?" data-confirm-style="danger">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                    <button type="submit" class="text-xs font-medium text-red-600 hover:underline dark:text-red-400">Löschen</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php if ($rmaLinks !== []): ?>
    <section class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">Automatisch angelegte Wartungsvorgänge</h2>
        <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
            <?php foreach ($rmaLinks as $link): ?>
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span class="text-slate-700 dark:text-slate-300"><?= e($link->createdAt->format('d.m.Y')) ?> · <?= e($templateNames[$link->templateId] ?? '?') ?> · <span class="text-xs text-slate-500 dark:text-slate-400"><?= e($link->triggerSummary) ?></span></span>
                    <span class="text-xs text-slate-500 dark:text-slate-400">
                        <?= $link->completedAt !== null ? 'abgeschlossen am ' . e($link->completedAt->format('d.m.Y')) : 'offen' ?>
                        · <a href="/inventurnummern/<?= e($unit->id) ?>/rma" class="text-brand-700 hover:underline dark:text-brand-400">RMA</a>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
