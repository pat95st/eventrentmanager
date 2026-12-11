<?php
/** @var \App\Domain\RoutineMaintenance\RoutineMaintenanceTemplate[] $templates */
/** @var array<string, int> $usage template id => number of articles */
/** @var ?DateTimeImmutable $lastCheckAt */

use App\Domain\RoutineMaintenance\Thresholds;
use App\Infrastructure\Http\Csrf;
use function App\Infrastructure\Http\e;

$csrf = e(Csrf::token());
?>
<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Routine-Wartungen</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">Wartung nach Betriebsstunden, Vermietungen oder einem festen Zeitintervall, z. B. Lampenwechsel nach 750 h oder Nebelmaschine reinigen nach 50 Vermietungen. Wird eine Wartung fällig, legt die Software automatisch einen RMA-Vorgang an. Zugeordnet werden die Vorlagen im Artikel unter „Routine-Wartungen“.</p>
    </div>
    <form method="post" action="/routine-wartungen/pruefen">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="zurueck" value="einstellungen">
        <button type="submit" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Jetzt prüfen</button>
    </form>
</div>

<div class="mb-6 overflow-hidden rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <?php if ($templates === []): ?>
        <p class="py-8 text-center text-sm text-slate-500 dark:text-slate-400">Noch keine Routine-Wartungen angelegt.</p>
    <?php else: ?>
        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
            <?php foreach ($templates as $template): ?>
                <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <div>
                        <a href="/einstellungen/routine-wartungen/<?= e($template->id) ?>" class="text-sm font-medium text-brand-700 hover:underline dark:text-brand-400"><?= e($template->name) ?></a>
                        <?php if (!$template->isActive): ?><span class="ml-2 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-500 dark:bg-slate-800 dark:text-slate-400">deaktiviert</span><?php endif; ?>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            nach <?= e($template->thresholds->describe()) ?> · <?= e($template->rmaKind->label()) ?> · <?= e($template->onDue->label()) ?>
                            · <?= (int) ($usage[$template->id] ?? 0) ?> Artikel
                        </p>
                    </div>
                    <a href="/einstellungen/routine-wartungen/<?= e($template->id) ?>" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Bearbeiten</a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>

<div class="mb-6 rounded-lg border border-dashed border-slate-300 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
    <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Neue Routine-Wartung</h2>
    <form method="post" action="/einstellungen/routine-wartungen">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <?php $formTemplate = null; require __DIR__ . '/_template_fields.php'; ?>
        <div class="mt-4 text-right">
            <button type="submit" class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700">Routine-Wartung anlegen</button>
        </div>
    </form>
</div>

<p class="text-xs text-slate-500 dark:text-slate-400">
    Betriebsstunden und Vermietungen werden bei jeder Rückgabe sofort geprüft. Das Zeitintervall prüft das Cron-Skript <code>bin/check-routine-maintenance.php</code> (täglich, z. B. <code>30 6 * * * php /pfad/zur/app/bin/check-routine-maintenance.php</code>) oder der Button „Jetzt prüfen“.
    <?php if ($lastCheckAt !== null): ?>Zuletzt geprüft am <?= e($lastCheckAt->format('d.m.Y H:i')) ?>.<?php else: ?>Bisher wurde noch nicht geprüft.<?php endif; ?>
</p>
