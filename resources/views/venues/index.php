<?php
/** @var \App\Domain\Venue\Venue[] $venues */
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
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100"><?= e(t('venues.title')) ?></h1>
    <a href="/veranstaltungsorte/neu" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">
        + <?= e(t('venues.new')) ?>
    </a>
</div>

<?php require __DIR__ . '/../partials/filter_panel_start.php'; ?>
<form method="get" action="/veranstaltungsorte" id="venues-filter-form" class="flex flex-wrap items-end gap-3 border-t border-slate-200 p-4 dark:border-slate-800">
    <div class="flex-1" style="flex: 1 1 14rem; min-width: 0;">
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('common.search')) ?></label>
        <input type="text" name="q" value="<?= e($search) ?>" placeholder="<?= e(t('venues.filter.search_placeholder')) ?>"
               class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
    </div>
    <?php $filterSubmitLabel = t('venues.filter.submit'); $filterResetUrl = '/veranstaltungsorte'; $filterResetLabel = t('venues.filter.reset'); require __DIR__ . '/../partials/filter_actions.php'; ?>
</form>
<?php require __DIR__ . '/../partials/filter_panel_end.php'; ?>

<div id="venues-table-container">
    <?php require __DIR__ . '/_table.php'; ?>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        initPaginatedList({
            container: '#venues-table-container',
            form: '#venues-filter-form',
            endpoint: '/veranstaltungsorte',
        });
    });
</script>
<?php require __DIR__ . '/../_map_modal.php'; /* Karten-Modal (außerhalb der per AJAX ersetzten Tabelle) */ ?>
