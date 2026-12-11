<?php
/** @var \App\Domain\Customer\Customer[] $customers */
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
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100"><?= e(t('customers.title')) ?></h1>
    <div class="flex flex-wrap items-center gap-2">
        <a href="/kunden/import" class="rounded-md border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
            <?= e(t('customers.import.link')) ?>
        </a>
        <a href="/kunden/neu" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">
            + <?= e(t('customers.new')) ?>
        </a>
    </div>
</div>

<?php require __DIR__ . '/../partials/filter_panel_start.php'; ?>
<form method="get" action="/kunden" id="customers-filter-form" class="flex flex-wrap items-end gap-3 border-t border-slate-200 p-4 dark:border-slate-800">
    <div class="min-w-0 flex-1" style="flex-basis:14rem">
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('common.search')) ?></label>
        <input type="text" name="q" value="<?= e($search) ?>" placeholder="<?= e(t('customers.filter.search_placeholder')) ?>"
               class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
    </div>
    <?php $filterSubmitLabel = t('customers.filter.submit'); $filterResetUrl = '/kunden'; $filterResetLabel = t('customers.filter.reset'); require __DIR__ . '/../partials/filter_actions.php'; ?>
</form>
<?php require __DIR__ . '/../partials/filter_panel_end.php'; ?>

<div id="customers-table-container">
    <?php require __DIR__ . '/_table.php'; ?>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        initPaginatedList({
            container: '#customers-table-container',
            form: '#customers-filter-form',
            endpoint: '/kunden',
        });
    });
</script>
