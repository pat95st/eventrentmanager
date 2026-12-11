<?php
/** @var \App\Application\Sale\Query\SaleListEntry[] $sales */
/** @var string $search */
/** @var int $page */
/** @var int $pageSize */
/** @var int $totalCount */
/** @var int $totalPages */
/** @var string $paginationBaseUrl */
/** @var array<string, string> $paginationQuery */

use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\t;
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100"><?= e(t('sales.title')) ?></h1>
</div>

<?php require __DIR__ . '/../partials/filter_panel_start.php'; ?>
<form method="get" action="/verkaeufe" id="sales-filter-form" class="grid grid-cols-1 gap-3 sm:grid-cols-4 border-t border-slate-200 p-4 dark:border-slate-800">
    <div class="sm:col-span-3">
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('sales.filter.search_label')) ?></label>
        <input type="text" name="q" value="<?= e($search) ?>" placeholder="<?= e(t('sales.filter.search_placeholder')) ?>"
               class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
    </div>
    <?php $filterSubmitLabel = t('sales.filter.submit'); $filterResetUrl = '/verkaeufe'; $filterResetLabel = t('sales.filter.reset'); require __DIR__ . '/../partials/filter_actions.php'; ?>
</form>
<?php require __DIR__ . '/../partials/filter_panel_end.php'; ?>

<div id="sales-table-container">
    <?php require __DIR__ . '/_table.php'; ?>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        initPaginatedList({
            container: '#sales-table-container',
            form: '#sales-filter-form',
            endpoint: '/verkaeufe',
        });
    });
</script>
