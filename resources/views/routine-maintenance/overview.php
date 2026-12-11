<?php
/**
 * Routine maintenance (migration 208): units whose maintenance is due, in
 * progress or due soon (or all with ?alle=1).
 *
 * @var list<array{inventoryNumberId: string, number: string, articleId: string, articleLabel: string, state: \App\Application\RoutineMaintenance\UnitMaintenanceState}> $rows
 * @var bool $showAll
 * @var ?DateTimeImmutable $lastCheckAt
 */

use App\Infrastructure\Http\Csrf;
use function App\Infrastructure\Http\e;
?>
<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Routine-Wartungen</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">
            <?= $showAll ? 'Alle Exemplare mit Routine-Wartungen.' : 'Exemplare, deren Wartung fällig, in Arbeit oder bald fällig ist.' ?>
            <?php if ($lastCheckAt !== null): ?>Zuletzt geprüft am <?= e($lastCheckAt->format('d.m.Y H:i')) ?>.<?php endif; ?>
        </p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <a href="/routine-wartungen<?= $showAll ? '' : '?alle=1' ?>" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"><?= $showAll ? 'Nur mit Handlungsbedarf' : 'Alle anzeigen' ?></a>
        <form method="post" action="/routine-wartungen/pruefen">
            <input type="hidden" name="csrf_token" value="<?= e(Csrf::token()) ?>">
            <button type="submit" class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700">Jetzt prüfen</button>
        </form>
    </div>
</div>

<div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <?php if ($rows === []): ?>
        <p class="py-8 text-center text-sm text-slate-500 dark:text-slate-400"><?= $showAll ? 'Noch keinem Artikel ist eine Routine-Wartung zugeordnet.' : 'Keine Routine-Wartung ist fällig oder bald fällig.' ?></p>
    <?php else: ?>
        <table class="min-w-full divide-y divide-slate-100 text-sm dark:divide-slate-800">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
                <tr>
                    <th class="px-4 py-2">Exemplar</th>
                    <th class="px-4 py-2">Wartung</th>
                    <th class="px-4 py-2">Stand</th>
                    <th class="px-4 py-2">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <?php foreach ($rows as $row): ?>
                    <?php $state = $row['state']; ?>
                    <tr>
                        <td class="px-4 py-2">
                            <a href="/inventurnummern/<?= e($row['inventoryNumberId']) ?>/routine-wartungen" class="font-mono text-brand-700 hover:underline dark:text-brand-400"><?= e($row['number']) ?></a>
                            <div class="text-xs text-slate-500 dark:text-slate-400"><?= e($row['articleLabel']) ?></div>
                        </td>
                        <td class="px-4 py-2 text-slate-700 dark:text-slate-300"><?= e($state->template->name) ?></td>
                        <td class="px-4 py-2 text-xs text-slate-600 dark:text-slate-400"><?= e($state->progress->describe()) ?></td>
                        <td class="px-4 py-2">
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium <?= e($state->status()->badgeClasses()) ?>"><?= e($state->status()->label()) ?></span>
                            <?php if ($state->openRma !== null): ?>
                                <a href="/inventurnummern/<?= e($row['inventoryNumberId']) ?>/rma" class="ml-1 text-xs text-brand-700 hover:underline dark:text-brand-400">RMA</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
