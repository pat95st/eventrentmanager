<?php
/** @var \App\Domain\Supplier\Supplier[] $suppliers */
/** @var string $search */

use App\Domain\Supplier\SupplierType;
/** @var int $page */
/** @var int $pageSize */
/** @var int $totalCount */
/** @var int $totalPages */
/** @var string $paginationBaseUrl */
/** @var array<string, string> $paginationQuery */

use function App\Infrastructure\Http\e;
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Lieferanten</h1>
    <a href="/lieferanten/neu" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">
        + Neuer Lieferant
    </a>
</div>

<?php require __DIR__ . '/../partials/filter_panel_start.php'; ?>
<form method="get" action="/lieferanten" id="suppliers-filter-form" class="flex flex-wrap items-end gap-3 border-t border-slate-200 p-4 dark:border-slate-800">
    <div class="flex-1" style="flex: 1 1 14rem; min-width: 0;">
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Suche</label>
        <input type="text" name="q" value="<?= e($search) ?>" placeholder="Name, Ort oder E-Mail"
               class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
    </div>
    <?php $filterResetUrl = '/lieferanten'; require __DIR__ . '/../partials/filter_actions.php'; ?>
</form>
<?php require __DIR__ . '/../partials/filter_panel_end.php'; ?>

<div id="suppliers-table-container">
    <?php require __DIR__ . '/_table.php'; ?>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        initPaginatedList({
            container: '#suppliers-table-container',
            form: '#suppliers-filter-form',
            endpoint: '/lieferanten',
        });
    });
</script>
