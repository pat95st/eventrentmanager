<?php
/** @var \App\Application\Subrental\Query\SubrentalListEntry[] $entries */
/** @var string $search */
/** @var \App\Domain\Subrental\SubrentalStatus|null $selectedStatus */
/** @var \App\Domain\Subrental\SubrentalStatus[] $statuses */
/** @var \App\Domain\Supplier\Supplier[] $suppliers */
/** @var string $selectedSupplier */
/** @var string $from */
/** @var string $until */
/** @var bool $dueOnly */

use function App\Infrastructure\Http\e;

$input = 'mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700';
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Fremdanmietungen</h1>
    <div class="flex flex-wrap items-center gap-2">
        <a href="/fremdanmietungen/auswertung" class="rounded-md border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Auswertung</a>
        <a href="/fremdanmietungen/neu" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">+ Neue Fremdanmietung</a>
    </div>
</div>

<form method="get" action="/fremdanmietungen" id="subrentals-filter-form" class="mb-6 grid grid-cols-1 gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-6 dark:border-slate-800 dark:bg-slate-900">
    <div class="sm:col-span-2">
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Suche</label>
        <input type="text" name="q" value="<?= e($search) ?>" placeholder="Nummer, Lieferant, Veranstaltung, Artikel" class="<?= $input ?>">
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Status</label>
        <select name="status" class="<?= $input ?>">
            <option value="">Alle</option>
            <?php foreach ($statuses as $status): ?>
                <option value="<?= e($status->value) ?>" <?= $selectedStatus === $status ? 'selected' : '' ?>><?= e($status->label()) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Lieferant</label>
        <select name="lieferant" class="<?= $input ?>">
            <option value="">Alle</option>
            <?php foreach ($suppliers as $supplier): ?>
                <option value="<?= e($supplier->id) ?>" <?= $selectedSupplier === $supplier->id ? 'selected' : '' ?>><?= e($supplier->name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Mietzeitraum von</label>
        <input type="date" name="von" value="<?= e($from) ?>" class="<?= $input ?>">
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">bis</label>
        <input type="date" name="bis" value="<?= e($until) ?>" class="<?= $input ?>">
    </div>
    <div class="flex flex-wrap items-center gap-4 sm:col-span-6">
        <label class="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
            <input type="checkbox" name="faellig" value="1" <?= $dueOnly ? 'checked' : '' ?> class="rounded border-slate-300 dark:border-slate-700">
            Nur fällige Rückgaben an Lieferanten
        </label>
        <button type="submit" class="rounded-md border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Filtern</button>
        <a href="/fremdanmietungen" class="text-sm text-slate-500 hover:underline dark:text-slate-400">Zurücksetzen</a>
    </div>
</form>

<div id="subrentals-table-container">
    <?php require __DIR__ . '/_table.php'; ?>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        initPaginatedList({
            container: '#subrentals-table-container',
            form: '#subrentals-filter-form',
            endpoint: '/fremdanmietungen',
        });
    });
</script>
