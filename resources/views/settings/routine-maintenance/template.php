<?php
/** @var \App\Domain\RoutineMaintenance\RoutineMaintenanceTemplate $template */
/** @var int $usage number of articles */

use App\Infrastructure\Http\Csrf;
use function App\Infrastructure\Http\e;

$csrf = e(Csrf::token());
?>
<div class="mb-6">
    <a href="/einstellungen/routine-wartungen" class="text-sm text-slate-500 hover:underline dark:text-slate-400">&larr; Alle Routine-Wartungen</a>
    <h1 class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100"><?= e($template->name) ?></h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">Zugeordnet zu <?= $usage ?> <?= $usage === 1 ? 'Artikel' : 'Artikeln' ?>.</p>
    <?php if (!$template->isActive): ?><p class="text-sm text-amber-700 dark:text-amber-400">Diese Routine-Wartung ist deaktiviert und wird nicht geprüft.</p><?php endif; ?>
</div>

<section class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
    <form method="post" action="/einstellungen/routine-wartungen/<?= e($template->id) ?>">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <?php $formTemplate = $template; require __DIR__ . '/_template_fields.php'; ?>
        <div class="mt-4 flex justify-end border-t border-slate-100 pt-3 dark:border-slate-800">
            <button type="submit" class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700">Speichern</button>
        </div>
    </form>
    <form method="post" action="/einstellungen/routine-wartungen/<?= e($template->id) ?>/loeschen" class="mt-2 text-right" data-confirm-key="routine_maintenance.delete" data-confirm="Routine-Wartung „<?= e($template->name) ?>“ löschen? Wird sie bereits verwendet, wird sie nur deaktiviert." data-confirm-style="danger">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <button type="submit" class="text-xs font-medium text-red-600 hover:underline dark:text-red-400">Routine-Wartung löschen</button>
    </form>
</section>
