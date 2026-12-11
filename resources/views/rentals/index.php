<?php
/** @var \App\Application\Rental\Query\RentalListEntry[] $rentals */
/** @var \App\Domain\Customer\Customer[] $customers */
/** @var string $search */
/** @var string|null $selectedCustomerId */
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
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100"><?= e(t('rentals.title')) ?></h1>
    <div class="flex items-center gap-3">
        <a href="/kalender" class="rounded-md border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
            <?= e(t('rentals.index.calendar')) ?>
        </a>
        <a href="/veranstaltungen/neu" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">
            + <?= e(t('rentals.new')) ?>
        </a>
    </div>
</div>

<?php require __DIR__ . '/../partials/filter_panel_start.php'; ?>
<form method="get" action="/veranstaltungen" id="rentals-filter-form" class="grid grid-cols-1 gap-3 sm:grid-cols-4 border-t border-slate-200 p-4 dark:border-slate-800">
    <div class="sm:col-span-2">
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('rentals.filter.search_label')) ?></label>
        <input type="text" name="q" value="<?= e($search) ?>" placeholder="<?= e(t('rentals.filter.search_placeholder')) ?>"
               class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('rentals.filter.customer_label')) ?></label>
        <select name="kunde" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
            <option value=""><?= e(t('rentals.filter.all')) ?></option>
            <?php foreach ($customers as $customer): ?>
                <option value="<?= e($customer->id) ?>" <?= $selectedCustomerId === $customer->id ? 'selected' : '' ?>>
                    <?= e($customer->displayName()) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php $filterSubmitLabel = t('rentals.filter.submit'); $filterResetUrl = '/veranstaltungen'; $filterResetLabel = t('rentals.filter.reset'); require __DIR__ . '/../partials/filter_actions.php'; ?>
</form>
<?php require __DIR__ . '/../partials/filter_panel_end.php'; ?>

<div id="rentals-table-container">
    <?php require __DIR__ . '/_table.php'; ?>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        initPaginatedList({
            container: '#rentals-table-container',
            form: '#rentals-filter-form',
            endpoint: '/veranstaltungen',
        });
    });
</script>
