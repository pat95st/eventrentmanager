<?php
/**
 * Cross-warehouse report "Lange nicht gesehen".
 *
 * @var array{months: int, cutoff: DateTimeImmutable, units: \App\Domain\InventoryCount\InventoryUnitSnapshot[]} $report
 * @var \App\Domain\Warehouse\Warehouse[] $warehouses
 * @var string $warehouseFilter
 */

use App\Domain\InventoryCount\InventoryCountReadModelInterface as Sources;
use function App\Infrastructure\Http\e;

$sourceLabels = [
    Sources::SOURCE_COUNT => 'Inventur',
    Sources::SOURCE_ISSUE => 'Ausgabe',
    Sources::SOURCE_RETURN => 'Rückgabe',
    Sources::SOURCE_REPAIR => 'aus Reparatur zurück',
    Sources::SOURCE_CREATED => 'angelegt',
];
$select = 'mt-1 rounded-md border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900';
?>

<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div>
        <a href="/inventuren" class="text-sm text-slate-500 hover:underline dark:text-slate-400">&larr; Inventur</a>
        <h1 class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100">Lange nicht gesehen</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">
            Aktive Exemplare, die seit dem <?= e($report['cutoff']->format('d.m.Y')) ?> weder bei einer Inventur gescannt noch ausgegeben, zurückgenommen oder aus der Reparatur zurückgekommen sind.
        </p>
    </div>
    <form method="get" action="/inventuren/lange-nicht-gesehen" class="flex flex-wrap items-end gap-3">
        <div>
            <label for="ns-months" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Monate</label>
            <input id="ns-months" type="number" name="monate" min="1" max="120" value="<?= $report['months'] ?>" class="<?= $select ?> w-24">
        </div>
        <div>
            <label for="ns-warehouse" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Lager</label>
            <select id="ns-warehouse" name="lager" class="<?= $select ?>">
                <option value="alle" <?= $warehouseFilter === 'alle' ? 'selected' : '' ?>>Alle</option>
                <option value="" <?= $warehouseFilter === '' ? 'selected' : '' ?>>Ohne Soll-Lager</option>
                <?php foreach ($warehouses as $warehouse): ?>
                    <option value="<?= e($warehouse->id) ?>" <?= $warehouseFilter === $warehouse->id ? 'selected' : '' ?>><?= e($warehouse->name) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">Anzeigen</button>
    </form>
</div>

<div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <table class="w-full text-sm" data-responsive>
        <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
            <tr>
                <th class="px-4 py-2 text-left">Inventarnummer</th>
                <th data-priority="3" class="px-4 py-2 text-left">Artikel</th>
                <th data-priority="2" class="px-4 py-2 text-left">Soll-Lager</th>
                <th class="px-4 py-2 text-left">Zuletzt gesehen</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <?php if ($report['units'] === []): ?>
                <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400 dark:text-slate-500">Keine Exemplare – alles in letzter Zeit gesehen.</td></tr>
            <?php endif; ?>
            <?php foreach ($report['units'] as $unit): ?>
                <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800" data-row-link="/inventurnummern/<?= e($unit->id) ?>">
                    <td class="whitespace-nowrap px-4 py-2"><a href="/inventurnummern/<?= e($unit->id) ?>" class="font-mono text-brand-700 hover:underline dark:text-brand-400"><?= e($unit->number) ?></a></td>
                    <td class="px-4 py-2 text-slate-700 dark:text-slate-300"><?= e($unit->articleLabel) ?></td>
                    <td class="px-4 py-2 text-slate-600 dark:text-slate-400"><?= e($unit->warehouseName ?? '–') ?></td>
                    <td class="whitespace-nowrap px-4 py-2 text-slate-600 dark:text-slate-400">
                        <?= $unit->lastSeenAt !== null ? e($unit->lastSeenAt->format('d.m.Y')) : 'nie' ?>
                        <span class="block text-xs text-slate-400 dark:text-slate-500"><?= e($sourceLabels[$unit->lastSeenSource ?? ''] ?? '') ?></span>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<p class="mt-3 text-xs text-slate-400 dark:text-slate-500"><?= count($report['units']) ?> Exemplar(e)</p>
