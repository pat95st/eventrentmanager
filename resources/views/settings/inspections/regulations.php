<?php
/** @var \App\Domain\Inspection\InspectionRegulation[] $regulations */

use App\Infrastructure\Http\Csrf;
use function App\Infrastructure\Http\e;

$csrf = e(Csrf::token());
$input = 'mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-900';
$label = 'block text-xs font-medium text-slate-600 dark:text-slate-400';
$fields = static function (?\App\Domain\Inspection\InspectionRegulation $r) use ($input, $label): void { ?>
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-6">
        <div class="sm:col-span-2">
            <label class="<?= $label ?>">Bezeichnung *</label>
            <input name="code" required maxlength="100" value="<?= e($r?->code ?? '') ?>" placeholder="z. B. DGUV Vorschrift 3" class="<?= $input ?>">
        </div>
        <div class="sm:col-span-2">
            <label class="<?= $label ?>">Titel</label>
            <input name="title" maxlength="255" value="<?= e($r?->title ?? '') ?>" placeholder="optional" class="<?= $input ?>">
        </div>
        <div>
            <label class="<?= $label ?>">Link</label>
            <input name="url" type="url" maxlength="500" value="<?= e($r?->url ?? '') ?>" placeholder="https://…" class="<?= $input ?>">
        </div>
        <div>
            <label class="<?= $label ?>">Reihenfolge</label>
            <input name="sort_order" type="number" value="<?= e((string) ($r?->sortOrder ?? '')) ?>" class="<?= $input ?>">
        </div>
    </div>
<?php };
?>
<div class="mb-6">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Prüfungsregelungen</h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">Vorschriften und Normen, auf denen die Prüfungstypen beruhen. Sie werden am Prüfungstyp ausgewählt und bei der Prüfung angezeigt.</p>
</div>

<div class="mb-6 space-y-3">
    <?php foreach ($regulations as $regulation): ?>
        <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 <?= $regulation->isActive ? '' : 'opacity-70' ?>">
            <form method="post" action="/einstellungen/pruefungen/regelungen/<?= e($regulation->id) ?>">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <?php $fields($regulation); ?>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                    <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><input type="checkbox" name="is_active" value="1" <?= $regulation->isActive ? 'checked' : '' ?>> Aktiv</label>
                    <div class="flex items-center gap-3">
                        <?php if ($regulation->url !== null): ?><a href="<?= e($regulation->url) ?>" target="_blank" rel="noopener" class="text-xs text-brand-700 hover:underline dark:text-brand-400">Link öffnen</a><?php endif; ?>
                        <button type="submit" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Speichern</button>
                    </div>
                </div>
            </form>
            <form method="post" action="/einstellungen/pruefungen/regelungen/<?= e($regulation->id) ?>/loeschen" class="mt-2 text-right" data-confirm-key="inspections.config.delete" data-confirm="Regelung „<?= e($regulation->code) ?>“ löschen? Wird sie verwendet, wird sie nur deaktiviert." data-confirm-style="danger">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <button type="submit" class="text-xs font-medium text-red-600 hover:underline dark:text-red-400">Löschen</button>
            </form>
        </div>
    <?php endforeach; ?>
</div>

<div class="rounded-lg border border-dashed border-slate-300 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
    <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Neue Regelung</h2>
    <form method="post" action="/einstellungen/pruefungen/regelungen">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <?php $fields(null); ?>
        <div class="mt-3 text-right"><button type="submit" class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700">Regelung anlegen</button></div>
    </form>
</div>
