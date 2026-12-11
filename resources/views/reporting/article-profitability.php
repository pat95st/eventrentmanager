<?php
/**
 * Article profitability (migration 204): which articles paid for themselves
 * and which are rarely rented – help for buying and selling equipment.
 *
 * @var \App\Application\Costing\Profitability\ArticleProfitabilityReport $report
 * @var \App\Application\Costing\Profitability\ArticleProfitability[] $rows
 * @var array{from: string, to: string, filter: string, category: string, search: string} $filter
 */

use App\Application\Costing\Profitability\ArticleProfitabilityReport;

use function App\Infrastructure\Http\e;

$money = static fn (float $value): string => number_format($value, 2, ',', '.');
$percent = static fn (?float $value): string => $value !== null ? number_format($value * 100, 1, ',', '.') . ' %' : '–';
$threshold = static fn (float $value): string => rtrim(rtrim(number_format($value, 1, ',', ''), '0'), ',') . ' %';
$query = http_build_query(array_filter([
    'von' => $filter['from'],
    'bis' => $filter['to'],
    'filter' => $filter['filter'] !== 'alle' ? $filter['filter'] : '',
    'kategorie' => $filter['category'],
    'q' => $filter['search'],
], static fn (string $value) => $value !== ''));
$input = 'mt-1 rounded-md border border-slate-300 px-2 py-2 text-sm dark:border-slate-700 dark:bg-slate-900';
$all = $report->articles;
$amortisedCount = count(array_filter($all, static fn ($row) => $row->amortisation()->isAmortised()));
$sellCount = count(array_filter($all, static fn ($row) => $row->sellCandidate));
$buyCount = count(array_filter($all, static fn ($row) => $row->buyCandidate));
$filterLink = static function (string $value) use ($filter): string {
    return '/berichte/artikel-rentabilitaet?' . http_build_query(array_filter(['von' => $filter['from'], 'bis' => $filter['to'], 'filter' => $value], static fn (string $v) => $v !== ''));
};
?>

<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Artikel-Rentabilität</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">Welche Artikel sich amortisiert haben und welche selten vermietet werden – als Hilfe beim Kauf und Verkauf.</p>
    </div>
    <div class="flex flex-wrap items-end gap-2">
        <a href="/berichte/artikel-rentabilitaet.csv?<?= e($query) ?>" class="rounded-md border border-slate-300 bg-white px-2 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">CSV-Export</a>
        <a href="/einstellungen/auswertungen" class="rounded-md border border-slate-300 bg-white px-2 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">Schwellenwerte</a>
    </div>
</div>

<form method="get" action="/berichte/artikel-rentabilitaet" class="mb-6 flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
    <div>
        <label for="von" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Zeitraum von</label>
        <input type="date" id="von" name="von" value="<?= e($filter['from']) ?>" class="<?= $input ?>">
    </div>
    <div>
        <label for="bis" class="block text-xs font-medium text-slate-600 dark:text-slate-400">bis</label>
        <input type="date" id="bis" name="bis" value="<?= e($filter['to']) ?>" class="<?= $input ?>">
    </div>
    <div>
        <label for="filter" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Anzeigen</label>
        <select id="filter" name="filter" class="<?= $input ?>">
            <?php foreach (ArticleProfitabilityReport::FILTERS as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= $value === $filter['filter'] ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="kategorie" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Kategorie</label>
        <select id="kategorie" name="kategorie" class="<?= $input ?>" style="max-width:14rem">
            <option value="">Alle Kategorien</option>
            <?php foreach ($report->categories() as $category): ?>
                <option value="<?= e($category) ?>" <?= $category === $filter['category'] ? 'selected' : '' ?>><?= e($category) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="q" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Artikel</label>
        <input type="search" id="q" name="q" value="<?= e($filter['search']) ?>" placeholder="Name …" class="<?= $input ?>">
    </div>
    <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Anzeigen</button>
</form>

<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
    <a href="<?= e($filterLink('amortisiert')) ?>" class="rounded-lg border border-slate-200 bg-white p-5 hover:border-brand-300 dark:border-slate-800 dark:bg-slate-900">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-400 dark:text-slate-500">Amortisiert</p>
        <p class="mt-1 text-2xl font-semibold text-emerald-700 dark:text-emerald-400"><?= $amortisedCount ?> <span class="text-base font-normal text-slate-500">von <?= count($all) ?></span></p>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Erlöse decken Einkaufspreis und Reparaturen</p>
    </a>
    <a href="<?= e($filterLink('verkaufen')) ?>" class="rounded-lg border border-slate-200 bg-white p-5 hover:border-brand-300 dark:border-slate-800 dark:bg-slate-900">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-400 dark:text-slate-500">Verkaufskandidaten</p>
        <p class="mt-1 text-2xl font-semibold text-amber-700 dark:text-amber-400"><?= $sellCount ?></p>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Auslastung unter <?= e($threshold($report->sellThresholdPercent)) ?></p>
    </a>
    <a href="<?= e($filterLink('kaufen')) ?>" class="rounded-lg border border-slate-200 bg-white p-5 hover:border-brand-300 dark:border-slate-800 dark:bg-slate-900">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-400 dark:text-slate-500">Kaufkandidaten</p>
        <p class="mt-1 text-2xl font-semibold text-brand-700 dark:text-brand-400"><?= $buyCount ?></p>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Auslastung über <?= e($threshold($report->buyThresholdPercent)) ?> oder Kauf statt Fremdanmietung in ≤ <?= $report->buyPaybackMonths ?> Monaten</p>
    </a>
</div>

<?php if ($report->missingRepairRate): ?>
    <p class="mb-4 rounded-md border border-amber-200 bg-amber-50 px-2 py-2 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-900/30 dark:text-amber-300">
        Eigenreparaturen mit erfassten Stunden sind nicht bewertet, weil kein Standard-Kostensatz hinterlegt ist (<a href="/einstellungen/auswertungen" class="underline">Einstellungen › Auswertungen</a>).
    </p>
<?php endif; ?>

<?php if ($rows === []): ?>
    <p class="rounded-lg border border-slate-200 bg-white p-6 text-sm text-slate-500 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400">Keine Artikel für diese Auswahl.</p>
<?php else: ?>
    <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
            <thead class="bg-slate-50 text-left text-xs font-medium uppercase tracking-wide text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
                <tr>
                    <th class="px-2 py-2">Artikel</th>
                    <th class="px-2 py-2 text-right">Geräte</th>
                    <th class="px-2 py-2 text-right">EK + Reparaturen</th>
                    <th class="px-2 py-2 text-right">Erlös</th>
                    <th class="px-2 py-2 text-right">Amortisation</th>
                    <th class="px-2 py-2 text-right">Auslastung</th>
                    <th class="px-2 py-2 text-right">Vermietungen</th>
                    <th class="px-2 py-2 text-right">RMA-Tage</th>
                    <th class="px-2 py-2 text-right">Fremd&shy;anmietung</th>
                    <th class="px-2 py-2">Empfehlung</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <?php foreach ($rows as $row):
                    $amortisation = $row->amortisation();
                    $progress = $amortisation->progress();
                    $forecast = $amortisation->forecastMonths();
                    $daysSince = $row->daysSinceLastRental($report->today);
                    $utilisation = $row->utilisation();
                    ?>
                    <tr class="align-top hover:bg-slate-50 dark:hover:bg-slate-800/50">
                        <td class="min-w-[12rem] px-2 py-2" data-sort-value="<?= e($row->name) ?>">
                            <a href="/artikel/<?= e($row->articleId) ?>#amortisation" class="font-medium text-slate-800 hover:underline dark:text-slate-200"><?= e($row->name) ?></a>
                            <span class="block text-xs text-slate-400 dark:text-slate-500">
                                <?= e($row->category ?? 'ohne Kategorie') ?>
                                <?php if (!$row->active): ?><span class="ml-1 rounded-full bg-slate-100 px-1.5 py-0.5 text-slate-600 dark:bg-slate-800 dark:text-slate-400">inaktiv</span><?php endif; ?>
                                <?php if ($row->unitsWithoutPrice() > 0): ?><span class="ml-1 rounded-full bg-red-100 px-1.5 py-0.5 text-red-700 dark:bg-red-900/40 dark:text-red-300">EK fehlt bei <?= $row->unitsWithoutPrice() ?></span><?php endif; ?>
                            </span>
                            <?php if ($row->units !== []): ?>
                                <button type="button" data-profitability-units="units-<?= e($row->articleId) ?>" aria-expanded="false" class="mt-1 text-xs text-brand-700 hover:underline dark:text-brand-400">▸ Je Gerät (<?= $row->unitCount() ?>)</button>
                            <?php endif; ?>
                        </td>
                        <td class="whitespace-nowrap px-2 py-2 text-right" data-sort-value="<?= $row->activeUnitCount() ?>"><?= $row->activeUnitCount() ?><?= $row->unitCount() !== $row->activeUnitCount() ? '<span class="text-slate-400"> / ' . $row->unitCount() . '</span>' : '' ?></td>
                        <td class="whitespace-nowrap px-2 py-2 text-right" data-sort-value="<?= e((string) ($row->purchaseTotal() + $row->repairCosts())) ?>">
                            <?= $row->units !== [] || $row->repairCosts() > 0 ? $money($row->purchaseTotal() + $row->repairCosts()) : '<span class="text-slate-400">–</span>' ?>
                            <?php if ($row->repairCosts() > 0): ?><span class="block text-xs text-slate-400">davon Rep. <?= $money($row->repairCosts()) ?></span><?php endif; ?>
                        </td>
                        <td class="whitespace-nowrap px-2 py-2 text-right" data-sort-value="<?= e((string) ($row->revenue() + $row->saleProceeds())) ?>">
                            <?= $money($row->revenue() + $row->saleProceeds()) ?>
                            <?php if ($row->saleProceeds() > 0): ?><span class="block text-xs text-slate-400">davon Verkauf <?= $money($row->saleProceeds()) ?></span><?php endif; ?>
                        </td>
                        <td class="whitespace-nowrap px-2 py-2 text-right" data-sort-value="<?= e((string) ($progress ?? -1)) ?>">
                            <?php if ($progress === null): ?>
                                <span class="text-slate-400">–</span>
                            <?php else: ?>
                                <div class="ml-auto h-1.5 w-20 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                    <div class="h-full <?= $amortisation->isAmortised() ? 'bg-emerald-500' : 'bg-brand-500' ?>" style="width: <?= (int) round(min(1.0, $progress) * 100) ?>%"></div>
                                </div>
                                <span class="<?= $amortisation->isAmortised() ? 'text-emerald-700 dark:text-emerald-400' : '' ?>"><?= number_format($progress * 100, 0, ',', '.') ?> %</span>
                                <?php if ($row->unitCount() > 1): ?><span class="block text-xs text-slate-400"><?= $row->amortisedUnits() ?>/<?= $row->unitCount() ?> Geräte</span><?php endif; ?>
                                <?php if ($forecast !== null): ?><span class="block text-xs text-slate-400">noch ca. <?= $forecast ?> Mon.</span><?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td class="whitespace-nowrap px-2 py-2 text-right" data-sort-value="<?= e((string) ($utilisation ?? -1)) ?>"><?= e($percent($utilisation)) ?></td>
                        <td class="whitespace-nowrap px-2 py-2 text-right" data-sort-value="<?= $row->rentals ?>">
                            <?= $row->rentals ?>
                            <span class="block text-xs text-slate-400"><?= $daysSince === null ? 'nie vermietet' : 'zuletzt vor ' . $daysSince . ' Tag' . ($daysSince === 1 ? '' : 'en') ?></span>
                        </td>
                        <td class="whitespace-nowrap px-2 py-2 text-right"><?= $row->rmaDays() > 0 ? $row->rmaDays() : '–' ?></td>
                        <td class="whitespace-nowrap px-2 py-2 text-right" data-sort-value="<?= e((string) $row->subrentalCost) ?>"><?= $row->subrentalCost > 0 ? $money($row->subrentalCost) : '–' ?></td>
                        <td class="px-2 py-2 text-xs">
                            <?php if ($row->buyCandidate): ?>
                                <span class="rounded-full bg-brand-100 px-2 py-0.5 font-medium text-brand-800 dark:bg-brand-900/40 dark:text-brand-300">Kaufen</span>
                                <span class="mt-1 block text-slate-500 dark:text-slate-400"><?= e((string) $row->buyReason) ?></span>
                            <?php elseif ($row->sellCandidate): ?>
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 font-medium text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">Verkaufen</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php if ($row->units !== []): ?>
                        <tr id="units-<?= e($row->articleId) ?>" data-sort-child hidden class="bg-slate-50/60 dark:bg-slate-800/30">
                            <td colspan="10" class="px-4 py-2">
                                <?php $profitabilityRow = $row; require __DIR__ . '/_profitability_units.php'; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <script>
        document.addEventListener('click', function (event) {
            var button = event.target.closest('[data-profitability-units]');
            if (!button) { return; }
            var row = document.getElementById(button.getAttribute('data-profitability-units'));
            if (!row) { return; }
            row.hidden = !row.hidden;
            button.setAttribute('aria-expanded', row.hidden ? 'false' : 'true');
            button.textContent = (row.hidden ? '▸' : '▾') + button.textContent.slice(1);
        });
    </script>
    <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">
        Erlös und Amortisation über die gesamte Nutzungszeit: Mietpositionen versendeter/bezahlter Rechnungen (Rabatte, Pauschalen und Zubehörpauschale anteilig, ohne fremdangemietete Stückzahl), aufgeteilt auf die ausgegebenen Geräte, sowie Verkaufserlöse.
        Reparaturen: RMA-Belege (netto), Eigenreparatur-Stunden × Standard-Kostensatz, Schäden auf Kulanz/intern ohne RMA.
        Auslastung, Vermietungen und Fremdanmietung im gewählten Zeitraum (<?= e((new DateTimeImmutable($filter['from']))->format('d.m.Y')) ?> – <?= e((new DateTimeImmutable($filter['to']))->format('d.m.Y')) ?>): vermietete Gerätetage ÷ verfügbare Gerätetage, RMA-Tage werden nur angezeigt.
        Die Prognose setzt den Erlös der letzten 12 Monate fort.
    </p>
<?php endif; ?>
