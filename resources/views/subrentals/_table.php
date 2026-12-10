<?php
/** @var \App\Application\Subrental\Query\SubrentalListEntry[] $entries */
/** @var int $page */
/** @var int $pageSize */
/** @var int $totalCount */
/** @var int $totalPages */
/** @var string $paginationBaseUrl */
/** @var array<string, string> $paginationQuery */

use function App\Infrastructure\Http\e;

$now = new DateTimeImmutable();
$money = static fn (float $value): string => number_format($value, 2, ',', '.') . ' €';
?>

<div class="overflow-hidden rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <?php if ($entries === []): ?>
        <p class="py-12 text-center text-sm text-slate-500 dark:text-slate-400">Keine Fremdanmietungen gefunden.</p>
    <?php else: ?>
        <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-left text-sm" data-responsive>
            <thead class="bg-slate-50 text-xs font-medium uppercase tracking-wide text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                <tr>
                    <th class="px-4 py-2.5">Nummer</th>
                    <th class="px-4 py-2.5">Lieferant</th>
                    <th data-priority="2" class="px-4 py-2.5">Veranstaltung</th>
                    <th data-priority="1" class="px-4 py-2.5">Mietzeitraum</th>
                    <th data-priority="1" class="px-4 py-2.5">Rückgabe bis</th>
                    <th data-priority="3" class="px-4 py-2.5 text-right">Kosten (netto)</th>
                    <th class="px-4 py-2.5">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <?php foreach ($entries as $entry): ?>
                    <?php $subrental = $entry->subrental; $overdue = $subrental->isReturnOverdue($now); ?>
                    <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800" data-row-link="/fremdanmietungen/<?= e($subrental->id) ?>">
                        <td class="px-4 py-3 font-mono text-xs font-medium text-slate-900 dark:text-slate-100"><?= e($subrental->subrentalNumber) ?></td>
                        <td class="px-4 py-3 text-slate-900 dark:text-slate-100"><?= e($entry->supplierName()) ?></td>
                        <td class="px-4 py-3 text-slate-600 dark:text-slate-400"><?= $entry->rental !== null ? e($entry->rental->eventName) : '–' ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600 dark:text-slate-400"><?= e($subrental->rentFrom->format('d.m.Y')) ?> – <?= e($subrental->rentUntil->format('d.m.Y')) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 <?= $overdue ? 'font-semibold text-red-600 dark:text-red-400' : 'text-slate-600 dark:text-slate-400' ?>"><?= e($subrental->returnDueAt->format('d.m.Y H:i')) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right text-slate-600 dark:text-slate-400">
                            <?= e($money($entry->effectiveCost)) ?>
                            <?php if ($subrental->directBilling): ?><span class="block text-xs text-amber-600 dark:text-amber-400">Direktabrechnung</span><?php endif; ?>
                        </td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium <?= e($subrental->status->badgeClasses()) ?>"><?= e($subrental->status->label()) ?></span>
                            <?php if ($overdue): ?><span class="ml-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700 dark:bg-red-950/40 dark:text-red-400">überfällig</span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../partials/pagination.php'; ?>
