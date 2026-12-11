<?php
/**
 * Opens the collapsible card around a list filter form. Close it with
 * partials/filter_panel_end.php right after </form>.
 *
 * Collapsed by default; it starts expanded when a filter is active (any
 * non-empty query parameter besides pagination), so active filters are
 * never hidden. A small "aktiv" badge marks that state in the header.
 *
 * Parameters (set before require, cleared afterwards):
 * @var string|null $filterPanelClass Extra classes for the card, e.g. the bottom margin (default "mb-6")
 */
use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\t;

$filterPanelActive = false;
foreach ($_GET as $filterPanelKey => $filterPanelValue) {
    if (in_array($filterPanelKey, ['page', 'pageSize'], true)) {
        continue;
    }
    if (is_array($filterPanelValue) ? $filterPanelValue !== [] : trim((string) $filterPanelValue) !== '') {
        $filterPanelActive = true;
        break;
    }
}
?>
<details class="group <?= e($filterPanelClass ?? 'mb-6') ?> rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900"<?= $filterPanelActive ? ' open' : '' ?>>
    <summary class="flex cursor-pointer list-none select-none items-center gap-2 rounded-lg px-4 py-3 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800/60 [&::-webkit-details-marker]:hidden">
        <svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform duration-150 group-open:rotate-90" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 5l5 5-5 5"/></svg>
        <?= e(t('common.filter')) ?>
        <?php if ($filterPanelActive): ?>
            <span class="rounded-full bg-brand-100 px-2 py-0.5 text-xs font-medium text-brand-700 dark:bg-brand-900/40 dark:text-brand-300"><?= e(t('common.filter_active')) ?></span>
        <?php endif; ?>
    </summary>
<?php unset($filterPanelClass, $filterPanelActive, $filterPanelKey, $filterPanelValue); ?>
