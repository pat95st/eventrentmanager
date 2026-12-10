<?php
/** @var \App\Application\Subrental\Query\SubrentalReport $report */
/** @var array<string, string> $filters */
/** @var \App\Domain\Category\Category[] $categories */
/** @var \App\Domain\Supplier\Supplier[] $suppliers */

use function App\Infrastructure\Http\e;

$input = 'mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700';
$money = static fn (?float $value): string => $value === null ? '–' : number_format($value, 2, ',', '.') . ' €';
$sortValue = static fn (?float $value): string => $value === null ? '' : (string) $value;
$csvQuery = http_build_query(array_filter($filters, static fn ($value) => $value !== ''));
$th = 'whitespace-nowrap px-3 py-2';
$td = 'whitespace-nowrap px-3 py-2 text-right';
?>

<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <a href="/fremdanmietungen" class="text-sm text-slate-500 hover:underline dark:text-slate-400">← Fremdanmietungen</a>
        <h1 class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100">Auswertung Fremdanmietungen</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">Welche Artikel werden oft fremd angemietet? Grundlage für Kaufentscheidungen. Berücksichtigt bestellte, erhaltene, zurückgegebene und abgeschlossene Fremdanmietungen mit Mietbeginn im Zeitraum; alle Beträge netto.</p>
    </div>
    <a href="/fremdanmietungen/auswertung.csv<?= $csvQuery !== '' ? '?' . e($csvQuery) : '' ?>" class="rounded-md border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">CSV-Export</a>
</div>

<form method="get" action="/fremdanmietungen/auswertung" class="mb-6 grid grid-cols-1 gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-5 dark:border-slate-800 dark:bg-slate-900">
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Von</label>
        <input type="date" name="von" value="<?= e($filters['von']) ?>" class="<?= $input ?>">
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Bis</label>
        <input type="date" name="bis" value="<?= e($filters['bis']) ?>" class="<?= $input ?>">
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Kategorie</label>
        <select name="kategorie" class="<?= $input ?>">
            <option value="">Alle</option>
            <?php foreach ($categories as $category): ?>
                <option value="<?= e($category->id) ?>" <?= $filters['kategorie'] === $category->id ? 'selected' : '' ?>><?= e($category->name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Lieferant</label>
        <select name="lieferant" class="<?= $input ?>">
            <option value="">Alle</option>
            <?php foreach ($suppliers as $supplier): ?>
                <option value="<?= e($supplier->id) ?>" <?= $filters['lieferant'] === $supplier->id ? 'selected' : '' ?>><?= e($supplier->name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="flex items-end gap-2">
        <button type="submit" class="rounded-md border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Anzeigen</button>
        <a href="/fremdanmietungen/auswertung" class="text-sm text-slate-500 hover:underline dark:text-slate-400">Zurücksetzen</a>
    </div>
</form>

<div class="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-4">
    <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <p class="text-2xl font-bold text-slate-900 dark:text-slate-100"><?= $report->subrentalCount ?></p>
        <p class="text-xs text-slate-500 dark:text-slate-400">Fremdanmietungen</p>
    </div>
    <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <p class="text-2xl font-bold text-slate-900 dark:text-slate-100"><?= e($money($report->totalOwnCost())) ?></p>
        <p class="text-xs text-slate-500 dark:text-slate-400">Kosten eigene Abrechnung</p>
    </div>
    <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <p class="text-2xl font-bold text-slate-900 dark:text-slate-100"><?= e($money($report->totalDirectCost())) ?></p>
        <p class="text-xs text-slate-500 dark:text-slate-400">Direkt an Veranstalter berechnet</p>
    </div>
    <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <p class="text-2xl font-bold text-slate-900 dark:text-slate-100"><?= e($money($report->extraCostsOwn + $report->extraCostsDirect)) ?></p>
        <p class="text-xs text-slate-500 dark:text-slate-400">davon Nebenkosten</p>
    </div>
</div>

<h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">Artikel</h2>
<div class="mb-8 overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <?php if ($report->articleRows === []): ?>
        <p class="py-10 text-center text-sm text-slate-500 dark:text-slate-400">Im Zeitraum wurden keine Katalogartikel fremd angemietet.</p>
    <?php else: ?>
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs font-medium uppercase tracking-wide text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                <tr>
                    <th class="<?= $th ?>">Artikel</th>
                    <th class="<?= $th ?>">Kategorie</th>
                    <th class="<?= $th ?> text-right">Anmietungen</th>
                    <th class="<?= $th ?> text-right">Veranst.</th>
                    <th class="<?= $th ?> text-right">Stück</th>
                    <th class="<?= $th ?> text-right">Stücktage</th>
                    <th class="<?= $th ?> text-right">Kosten eigen</th>
                    <th class="<?= $th ?> text-right">Kosten direkt</th>
                    <th class="<?= $th ?> text-right">je Stücktag</th>
                    <th class="<?= $th ?> text-right">Einkaufspreis</th>
                    <th class="<?= $th ?> text-right" title="Mietkosten im Zeitraum im Verhältnis zum Einkaufspreis eines Stücks">Kosten/EK</th>
                    <th class="<?= $th ?> text-right" title="Stücktage, nach denen sich der Kauf eines Stücks gelohnt hätte">Break-even</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <?php foreach ($report->articleRows as $row): ?>
                    <?php $ratio = $row->purchaseRatio(); $breakEven = $row->breakEvenPieceDays(); ?>
                    <tr>
                        <td class="px-3 py-2 font-medium text-slate-900 dark:text-slate-100">
                            <?php if ($row->articleId !== null): ?><a href="/artikel/<?= e($row->articleId) ?>" class="hover:underline"><?= e($row->label) ?></a><?php else: ?><?= e($row->label) ?><?php endif; ?>
                        </td>
                        <td class="px-3 py-2 text-slate-600 dark:text-slate-400"><?= e($row->categoryName ?? '–') ?></td>
                        <td class="<?= $td ?>"><?= $row->subrentalCount ?></td>
                        <td class="<?= $td ?>"><?= $row->eventCount ?></td>
                        <td class="<?= $td ?>"><?= $row->quantity ?></td>
                        <td class="<?= $td ?>"><?= $row->pieceDays ?></td>
                        <td class="<?= $td ?>" data-sort-value="<?= $row->ownCost ?>"><?= e($money($row->ownCost)) ?></td>
                        <td class="<?= $td ?>" data-sort-value="<?= $row->directCost ?>"><?= e($money($row->directCost)) ?></td>
                        <td class="<?= $td ?>" data-sort-value="<?= e($sortValue($row->costPerPieceDay())) ?>"><?= e($money($row->costPerPieceDay())) ?></td>
                        <td class="<?= $td ?>" data-sort-value="<?= e($sortValue($row->purchasePrice)) ?>"><?= e($money($row->purchasePrice)) ?></td>
                        <td class="<?= $td ?> <?= $ratio !== null && $ratio >= 1 ? 'font-semibold text-emerald-700 dark:text-emerald-400' : '' ?>" data-sort-value="<?= e($sortValue($ratio)) ?>">
                            <?= $ratio !== null ? e(number_format($ratio * 100, 0, ',', '.')) . ' %' : '–' ?>
                        </td>
                        <td class="<?= $td ?>" data-sort-value="<?= $breakEven ?? '' ?>"><?= $breakEven !== null ? $breakEven . ' Tage' : '–' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<p class="-mt-6 mb-8 text-xs text-slate-500 dark:text-slate-400">Kosten/EK ab 100 % (grün): Die Mietkosten im Zeitraum haben den Einkaufspreis eines Stücks erreicht. Tatsächliche Kosten laut Beleg werden anteilig auf die Positionen verteilt; Nebenkosten sind nicht enthalten.</p>

<h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">Freitext-Positionen</h2>
<div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <?php if ($report->freeTextRows === []): ?>
        <p class="py-10 text-center text-sm text-slate-500 dark:text-slate-400">Keine Freitext-Positionen im Zeitraum.</p>
    <?php else: ?>
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs font-medium uppercase tracking-wide text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                <tr>
                    <th class="<?= $th ?>">Bezeichnung</th>
                    <th class="<?= $th ?> text-right">Anmietungen</th>
                    <th class="<?= $th ?> text-right">Veranst.</th>
                    <th class="<?= $th ?> text-right">Stück</th>
                    <th class="<?= $th ?> text-right">Kosten eigen</th>
                    <th class="<?= $th ?> text-right">Kosten direkt</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <?php foreach ($report->freeTextRows as $row): ?>
                    <tr>
                        <td class="px-3 py-2 text-slate-900 dark:text-slate-100"><?= e($row->label) ?></td>
                        <td class="<?= $td ?>"><?= $row->subrentalCount ?></td>
                        <td class="<?= $td ?>"><?= $row->eventCount ?></td>
                        <td class="<?= $td ?>"><?= $row->quantity ?></td>
                        <td class="<?= $td ?>" data-sort-value="<?= $row->ownCost ?>"><?= e($money($row->ownCost)) ?></td>
                        <td class="<?= $td ?>" data-sort-value="<?= $row->directCost ?>"><?= e($money($row->directCost)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
