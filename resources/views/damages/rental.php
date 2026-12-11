<?php
/** @var \App\Domain\Rental\Rental $rental */
/** @var string|null $customerName */
/** @var \App\Domain\Damage\Damage[] $damages */
/** @var \App\Application\Damage\DamageLabels $labels */
/** @var \App\Domain\Rental\RentalIssuedItem[] $issuedItems */
/** @var bool $canManage */

use function App\Infrastructure\Http\e;

$csrf = \App\Infrastructure\Http\Csrf::token();
$money = static fn (?string $v): string => $v !== null ? number_format((float) $v, 2, ',', '.') . ' €' : '–';
$billable = array_values(array_filter($damages, static fn ($d) => $d->isBillable()));
?>

<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <a href="/veranstaltungen/<?= e($rental->id) ?>" class="text-sm text-slate-500 hover:underline dark:text-slate-400">&larr; <?= e($rental->eventName) ?></a>
        <h1 class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100">Schäden</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400"><?= e($customerName ?? '') ?> · <?= e($rental->startDate->format('d.m.Y')) ?> – <?= e($rental->endDate->format('d.m.Y')) ?></p>
    </div>
    <a href="/schaeden/neu?veranstaltung=<?= e($rental->id) ?>" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">+ Schaden melden</a>
</div>

<form method="post" action="/veranstaltungen/<?= e($rental->id) ?>/schadensabrechnung">
    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
    <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <?php if ($damages === []): ?>
            <p class="p-6 text-sm text-slate-500 dark:text-slate-400">Für diese Veranstaltung ist kein Schaden gemeldet.</p>
        <?php else: ?>
            <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
                <thead class="bg-slate-50 text-left text-xs font-medium uppercase tracking-wide text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
                    <tr>
                        <?php if ($canManage): ?><th class="w-8 px-4 py-3"></th><?php endif; ?>
                        <th class="px-4 py-3">Schaden</th>
                        <th class="px-4 py-3">Material</th>
                        <th class="px-4 py-3">Haftung</th>
                        <th class="px-4 py-3 text-right">Betrag</th>
                        <th class="px-4 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <?php foreach ($damages as $damage): ?>
                        <tr>
                            <?php if ($canManage): ?>
                                <td class="px-4 py-3">
                                    <?php if ($damage->isBillable()): ?>
                                        <input type="checkbox" name="damage_ids[]" value="<?= e($damage->id) ?>" checked aria-label="Abrechnen">
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td class="px-4 py-3">
                                <a href="/schaeden/<?= e($damage->id) ?>" class="font-medium text-brand-700 hover:underline dark:text-brand-400"><?= e($damage->title) ?></a>
                                <span class="block text-xs text-slate-500"><?= e($damage->reportedAt->format('d.m.Y')) ?><?= $damage->reportedByName !== null ? ' · ' . e($damage->reportedByName) : '' ?></span>
                            </td>
                            <td class="px-4 py-3 text-slate-700 dark:text-slate-300">
                                <?= e($labels->article($damage->articleId) ?? '–') ?>
                                <?php if ($damage->inventoryNumberId !== null): ?><span class="block font-mono text-xs text-slate-500"><?= e($labels->unitNumber($damage->inventoryNumberId) ?? '') ?></span><?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-slate-700 dark:text-slate-300"><?= e($damage->liability->label()) ?></td>
                            <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums"><?= e($money($damage->billableAmount())) ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium <?= $damage->status->badgeClasses() ?>"><?= e($damage->status->label()) ?></span>
                                <?php if ($damage->invoiceId !== null): ?><a href="/rechnungen/<?= e($damage->invoiceId) ?>" class="ml-1 text-xs text-brand-700 hover:underline dark:text-brand-400">Abrechnung</a><?php endif; ?>
                                <?php if ($damage->status === \App\Domain\Damage\DamageStatus::Vorlaeufig && $damage->accessoryReturnDeadline !== null): ?>
                                    <?php // Missing accessories (migration 209): not billable until confirmed. ?>
                                    <span class="block text-xs <?= $damage->isReturnOverdue(new DateTimeImmutable('today')) ? 'font-medium text-red-600 dark:text-red-400' : 'text-slate-500' ?>">Nachlieferung bis <?= e($damage->accessoryReturnDeadline->format('d.m.Y')) ?> – noch nicht abrechenbar</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <?php if ($canManage): ?>
        <div class="mt-4 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-1 text-sm font-semibold text-slate-700 dark:text-slate-300">Schadensabrechnung</h2>
            <?php if ($billable === []): ?>
                <p class="text-slate-500 dark:text-slate-400">Abrechnen lassen sich bewertete Schäden, die der Kunde trägt und die einen Betrag haben.</p>
            <?php else: ?>
                <p class="mb-3 text-slate-500 dark:text-slate-400">Die ausgewählten Schäden werden als Entwurf einer Schadensabrechnung an den Kunden angelegt (eine Position je Schaden, ohne Zubehörpauschale). Versand, Zahllink und Mahnwesen funktionieren wie bei jeder Rechnung.</p>
                <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Schadensabrechnung erstellen</button>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</form>
