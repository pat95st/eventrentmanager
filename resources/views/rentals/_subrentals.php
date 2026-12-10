<?php
/**
 * Subrentals of the event and (administrators only) the calculation with
 * contribution margin (migration 198).
 *
 * @var \App\Domain\Rental\Rental $rental
 * @var array<string, mixed>|null $subrentalBox
 */

use function App\Infrastructure\Http\e;

if (!isset($subrentalBox) || $subrentalBox === null) {
    return;
}
/** @var \App\Application\Subrental\Query\SubrentalListEntry[] $entries */
$entries = $subrentalBox['entries'];
/** @var \App\Application\Subrental\RentalCalculation|null $calculation */
$calculation = $subrentalBox['calculation'];
$canManage = (bool) $subrentalBox['canManage'];
$money = static fn (float $value): string => number_format($value, 2, ',', '.') . ' €';
$now = new DateTimeImmutable();

if ($entries === [] && !$canManage && $calculation === null) {
    return;
}
?>
<?php if ($entries !== [] || $canManage): ?>
<section class="mb-6 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300">Fremdanmietungen</h2>
        <?php if ($canManage): ?>
            <a href="/fremdanmietungen/neu?veranstaltung=<?= e($rental->id) ?>" class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">+ Neue Fremdanmietung</a>
        <?php endif; ?>
    </div>
    <?php if ($entries === []): ?>
        <p class="text-sm text-slate-500 dark:text-slate-400">Für diese Veranstaltung wurde kein Material fremd angemietet.</p>
    <?php else: ?>
        <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
            <?php foreach ($entries as $entry): ?>
                <?php $subrental = $entry->subrental; $overdue = $subrental->isReturnOverdue($now); ?>
                <li class="flex flex-wrap items-start justify-between gap-2 py-2">
                    <div>
                        <a href="/fremdanmietungen/<?= e($subrental->id) ?>" class="font-medium text-brand-700 hover:underline dark:text-brand-400"><?= e($subrental->subrentalNumber) ?></a>
                        <span class="text-slate-600 dark:text-slate-400">· <?= e($entry->supplierName()) ?></span>
                        <span class="ml-1 rounded-full px-2 py-0.5 text-xs font-medium <?= e($subrental->status->badgeClasses()) ?>"><?= e($subrental->status->label()) ?></span>
                        <?php if ($subrental->directBilling): ?><span class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-950/40 dark:text-amber-300">Direktabrechnung</span><?php endif; ?>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">
                            <?= e(implode(', ', array_map(static fn ($view) => $view->item->quantity . '× ' . $view->label, $entry->items))) ?>
                        </span>
                    </div>
                    <div class="text-right text-xs text-slate-500 dark:text-slate-400">
                        <?= e($subrental->rentFrom->format('d.m.')) ?> – <?= e($subrental->rentUntil->format('d.m.Y')) ?>
                        <span class="block <?= $overdue ? 'font-semibold text-red-600 dark:text-red-400' : '' ?>">Rückgabe bis <?= e($subrental->returnDueAt->format('d.m.Y H:i')) ?></span>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($calculation !== null): ?>
<?php $margin = $calculation->margin(); $percent = $calculation->marginPercent(); ?>
<section class="mb-6 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
    <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Kalkulation <span class="font-normal text-slate-400">(nur Administration, netto)</span></h2>
    <dl class="space-y-1 text-sm">
        <div class="flex justify-between gap-3">
            <dt class="text-slate-600 dark:text-slate-400">
                Umsatz
                <?php if ($calculation->revenue->source === 'offer'): ?><span class="text-xs text-slate-400">(laut Angebot)</span>
                <?php elseif ($calculation->revenue->source === 'none'): ?><span class="text-xs text-slate-400">(noch kein Angebot / keine Rechnung)</span>
                <?php else: ?><span class="text-xs text-slate-400">(laut Rechnungen)</span><?php endif; ?>
                <?php foreach ($calculation->revenue->documents as $document): ?>
                    <span class="block text-xs">
                        <?php if ($document['href'] !== null): ?><a href="<?= e($document['href']) ?>" class="text-brand-700 hover:underline dark:text-brand-400"><?= e($document['label']) ?></a><?php else: ?><?= e($document['label']) ?><?php endif; ?>
                        : <?= e($money($document['amount'])) ?>
                    </span>
                <?php endforeach; ?>
            </dt>
            <dd class="font-medium text-slate-900 dark:text-slate-100"><?= e($money($calculation->revenue->net)) ?></dd>
        </div>
        <?php foreach ($calculation->costs as $cost): ?>
            <div class="flex justify-between gap-3">
                <dt class="text-slate-600 dark:text-slate-400">
                    − <?php if ($cost->href !== null): ?><a href="<?= e($cost->href) ?>" class="hover:underline"><?= e($cost->label) ?></a><?php else: ?><?= e($cost->label) ?><?php endif; ?>
                    <span class="text-xs text-slate-400"><?= $cost->planned ? '(geplant)' : '(laut Beleg)' ?></span>
                </dt>
                <dd class="text-slate-900 dark:text-slate-100">−<?= e($money($cost->amount)) ?></dd>
            </div>
        <?php endforeach; ?>
        <div class="flex justify-between gap-3 border-t border-slate-200 pt-1 font-semibold dark:border-slate-700">
            <dt>Deckungsbeitrag</dt>
            <dd class="<?= $margin < 0 ? 'text-red-600 dark:text-red-400' : 'text-emerald-700 dark:text-emerald-400' ?>">
                <?= e($money($margin)) ?><?= $percent !== null ? ' (' . e(number_format($percent, 1, ',', '.')) . ' %)' : '' ?>
            </dd>
        </div>
    </dl>
    <?php if ($calculation->hasPlannedCosts()): ?>
        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Geplante Kosten werden durch den Betrag des verknüpften Belegs ersetzt, sobald er vorliegt.</p>
    <?php endif; ?>
    <?php if ($calculation->directBilled !== []): ?>
        <div class="mt-3 border-t border-slate-100 pt-2 text-xs text-slate-500 dark:border-slate-800 dark:text-slate-400">
            <p class="font-medium">Direkt an den Veranstalter berechnet (nur zur Info, nicht abgezogen):</p>
            <?php foreach ($calculation->directBilled as $cost): ?>
                <p><?= e($cost->label) ?>: <?= e($money($cost->amount)) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if ($calculation->costs === [] && $calculation->directBilled === []): ?>
        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Bisher sind keine Kosten erfasst (derzeit werden Fremdanmietungen berücksichtigt).</p>
    <?php endif; ?>
</section>
<?php endif; ?>
