<?php
/** @var \App\Domain\Inspection\InspectionRight[] $rights */
/** @var array<string, list<array{name: string, validUntil: ?\DateTimeImmutable, active: bool}>> $holders */
/** @var \App\Domain\Inspection\InspectionType[] $types */

use App\Infrastructure\Http\Csrf;
use function App\Infrastructure\Http\e;

$csrf = e(Csrf::token());
$input = 'mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-900';
$label = 'block text-xs font-medium text-slate-600 dark:text-slate-400';
$today = new DateTimeImmutable('today');
?>
<div class="mb-6">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Prüfrechte</h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">Befähigungen wie „Elektrofachkraft“. Ein Prüfungstyp verlangt eines seiner Prüfrechte zum Erfassen; vergeben werden sie in der <a href="/benutzer" class="underline">Benutzerverwaltung</a>, optional mit Ablaufdatum.</p>
</div>

<div class="mb-6 space-y-3">
    <?php foreach ($rights as $right): ?>
        <?php $usedBy = array_filter($types, static fn ($t) => in_array($right->id, $t->rightIds, true)); ?>
        <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 <?= $right->isActive ? '' : 'opacity-70' ?>">
            <form method="post" action="/einstellungen/pruefungen/pruefrechte/<?= e($right->id) ?>">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="<?= $label ?>">Name *</label>
                        <input name="name" required maxlength="150" value="<?= e($right->name) ?>" class="<?= $input ?>">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="<?= $label ?>">Beschreibung</label>
                        <input name="description" maxlength="2000" value="<?= e($right->description ?? '') ?>" class="<?= $input ?>">
                    </div>
                </div>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                    <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><input type="checkbox" name="is_active" value="1" <?= $right->isActive ? 'checked' : '' ?>> Aktiv</label>
                    <button type="submit" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Speichern</button>
                </div>
            </form>
            <div class="mt-3 grid grid-cols-1 gap-3 border-t border-slate-100 pt-3 text-xs text-slate-600 sm:grid-cols-2 dark:border-slate-800 dark:text-slate-400">
                <div>
                    <p class="font-medium text-slate-700 dark:text-slate-300">Nötig für</p>
                    <p><?= $usedBy === [] ? '–' : e(implode(', ', array_map(static fn ($t) => $t->name, $usedBy))) ?></p>
                </div>
                <div>
                    <p class="font-medium text-slate-700 dark:text-slate-300">Vergeben an</p>
                    <?php if (($holders[$right->id] ?? []) === []): ?>
                        <p>–</p>
                    <?php else: ?>
                        <ul>
                            <?php foreach ($holders[$right->id] as $holder): ?>
                                <?php $expired = $holder['validUntil'] !== null && $holder['validUntil'] < $today; ?>
                                <li class="<?= $expired || !$holder['active'] ? 'text-red-600 dark:text-red-400' : '' ?>">
                                    <?= e($holder['name']) ?><?= $holder['validUntil'] !== null ? ' – bis ' . e($holder['validUntil']->format('d.m.Y')) : '' ?><?= $expired ? ' (abgelaufen)' : '' ?><?= $holder['active'] ? '' : ' (Benutzer deaktiviert)' ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
            <form method="post" action="/einstellungen/pruefungen/pruefrechte/<?= e($right->id) ?>/loeschen" class="mt-2 text-right" data-confirm-key="inspections.config.delete" data-confirm="Prüfrecht „<?= e($right->name) ?>“ löschen? Wird es verwendet, wird es nur deaktiviert." data-confirm-style="danger">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <button type="submit" class="text-xs font-medium text-red-600 hover:underline dark:text-red-400">Löschen</button>
            </form>
        </div>
    <?php endforeach; ?>
</div>

<div class="rounded-lg border border-dashed border-slate-300 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
    <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Neues Prüfrecht</h2>
    <form method="post" action="/einstellungen/pruefungen/pruefrechte">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div>
                <label class="<?= $label ?>">Name *</label>
                <input name="name" required maxlength="150" placeholder="z. B. Sachkundiger Kettenzüge" class="<?= $input ?>">
            </div>
            <div class="sm:col-span-2">
                <label class="<?= $label ?>">Beschreibung</label>
                <input name="description" maxlength="2000" class="<?= $input ?>">
            </div>
        </div>
        <div class="mt-3 text-right"><button type="submit" class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700">Prüfrecht anlegen</button></div>
    </form>
</div>
