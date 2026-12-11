<?php
/** @var \App\Application\OrderConfirmation\Query\OrderConfirmationListEntry[] $orderConfirmations */
/** @var string $search */
/** @var \App\Domain\OrderConfirmation\OrderConfirmationStatus|null $selectedStatus */
/** @var \App\Domain\OrderConfirmation\OrderConfirmationStatus[] $statuses */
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
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100"><?= e(t('order_confirmations.title')) ?></h1>
    <a href="/auftragsbestaetigungen/neu" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">
        + <?= e(t('order_confirmations.new')) ?>
    </a>
</div>

<?php require __DIR__ . '/../partials/filter_panel_start.php'; ?>
<form method="get" action="/auftragsbestaetigungen" id="order-confirmations-filter-form" class="grid grid-cols-1 gap-3 sm:grid-cols-4 border-t border-slate-200 p-4 dark:border-slate-800">
    <div class="sm:col-span-2">
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('order_confirmations.filter.search_label')) ?></label>
        <input type="text" name="q" value="<?= e($search) ?>" placeholder="<?= e(t('order_confirmations.filter.search_placeholder')) ?>"
               class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('order_confirmations.filter.status_label')) ?></label>
        <select name="status" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
            <option value=""><?= e(t('order_confirmations.filter.all')) ?></option>
            <?php foreach ($statuses as $status): ?>
                <option value="<?= e($status->value) ?>" <?= $selectedStatus === $status ? 'selected' : '' ?>>
                    <?= e($status->label()) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php $filterSubmitLabel = t('order_confirmations.filter.submit'); $filterResetUrl = '/auftragsbestaetigungen'; $filterResetLabel = t('order_confirmations.filter.reset'); require __DIR__ . '/../partials/filter_actions.php'; ?>
</form>
<?php require __DIR__ . '/../partials/filter_panel_end.php'; ?>

<div id="order-confirmations-table-container">
    <?php require __DIR__ . '/_table.php'; ?>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        initPaginatedList({
            container: '#order-confirmations-table-container',
            form: '#order-confirmations-filter-form',
            endpoint: '/auftragsbestaetigungen',
        });
    });
</script>
