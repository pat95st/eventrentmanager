<?php
/** @var \App\Application\Damage\Query\DamageListResult $result */
/** @var int $page */
/** @var int $pageSize */
/** @var int $totalCount */
/** @var int $totalPages */
/** @var string $paginationBaseUrl */
/** @var array<string, string> $paginationQuery */

use function App\Infrastructure\Http\e;

$money = static fn (?string $v): string => $v !== null ? number_format((float) $v, 2, ',', '.') . ' €' : '–';
?>
<div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <?php if ($result->entries === []): ?>
        <p class="p-6 text-sm text-slate-500 dark:text-slate-400">Keine Schäden gefunden.</p>
    <?php else: ?>
        <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
            <thead class="bg-slate-50 text-left text-xs font-medium uppercase tracking-wide text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
                <tr>
                    <th class="px-4 py-3">Gemeldet</th>
                    <th class="px-4 py-3">Schaden</th>
                    <th class="px-4 py-3">Material</th>
                    <th class="px-4 py-3">Veranstaltung / Kunde</th>
                    <th class="px-4 py-3">Haftung</th>
                    <th class="px-4 py-3 text-right">Betrag</th>
                    <th class="px-4 py-3">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <?php foreach ($result->entries as $entry): ?>
                    <?php $damage = $entry->damage; ?>
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600 dark:text-slate-400"><?= e($damage->reportedAt->format('d.m.Y')) ?></td>
                        <td class="px-4 py-3">
                            <a href="/schaeden/<?= e($damage->id) ?>" class="font-medium text-brand-700 hover:underline dark:text-brand-400"><?= e($damage->title) ?></a>
                            <?php if ($damage->isTotalLoss): ?><span class="ml-1 text-xs text-red-600 dark:text-red-400">Verlust/Totalschaden</span><?php endif; ?>
                        </td>
                        <td class="px-4 py-3 text-slate-700 dark:text-slate-300">
                            <?= e($entry->articleLabel ?? '–') ?>
                            <?php if ($entry->inventoryNumber !== null): ?><span class="block font-mono text-xs text-slate-500"><?= e($entry->inventoryNumber) ?></span><?php endif; ?>
                        </td>
                        <td class="px-4 py-3 text-slate-700 dark:text-slate-300">
                            <?php if ($damage->rentalId !== null): ?>
                                <a href="/veranstaltungen/<?= e($damage->rentalId) ?>/schaeden" class="hover:underline"><?= e($entry->rentalName ?? '–') ?></a>
                                <span class="block text-xs text-slate-500"><?= e($entry->customerName ?? '') ?></span>
                            <?php else: ?>
                                <span class="text-slate-500">intern</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3 text-slate-700 dark:text-slate-300"><?= e($damage->liability->label()) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">
                            <?= e($money($damage->billableAmount())) ?>
                            <?php if ($damage->finalAmount === null && $damage->estimatedAmount !== null): ?><span class="block text-xs text-slate-400">geschätzt</span><?php endif; ?>
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium <?= $damage->status->badgeClasses() ?>"><?= e($damage->status->label()) ?></span>
                            <?php if ($damage->status === \App\Domain\Damage\DamageStatus::Vorlaeufig && $damage->accessoryReturnDeadline !== null): ?>
                                <?php // Missing accessories (migration 209): deadline for the late delivery. ?>
                                <span class="block text-xs <?= $damage->isReturnOverdue(new DateTimeImmutable('today')) ? 'font-medium text-red-600 dark:text-red-400' : 'text-slate-500' ?>">
                                    <?= $damage->isReturnOverdue(new DateTimeImmutable('today')) ? 'Frist abgelaufen am ' : 'Nachlieferung bis ' ?><?= e($damage->accessoryReturnDeadline->format('d.m.Y')) ?>
                                </span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../partials/pagination.php'; ?>
