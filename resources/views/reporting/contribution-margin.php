<?php
/**
 * Contribution margin per event (migration 203): revenue against personnel,
 * travel, subrentals, wear and other costs of all events starting in a period.
 *
 * @var \App\Application\Costing\ContributionMarginOverview $overview
 * @var array{from: string, to: string, customerId: string, onlyFinished: bool} $filter
 * @var \App\Domain\Customer\Customer[] $customers
 */

use App\Application\Costing\CostCategory;

use function App\Infrastructure\Http\e;

$money = static fn (float $value): string => number_format($value, 2, ',', '.');
$percent = static fn (?float $value): string => $value !== null ? number_format($value, 1, ',', '.') . ' %' : '–';
$marginClass = static fn (float $value): string => $value < 0 ? 'text-red-600 dark:text-red-400' : 'text-emerald-700 dark:text-emerald-400';
$categories = CostCategory::cases();
$totals = $overview->totalCostsByCategory();
$query = http_build_query(array_filter([
    'von' => $filter['from'],
    'bis' => $filter['to'],
    'kunde' => $filter['customerId'],
    'abgeschlossen' => $filter['onlyFinished'] ? '1' : '',
], static fn (string $value) => $value !== ''));
$input = 'mt-1 rounded-md border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900';
$preliminaryCount = count(array_filter($overview->rows, static fn ($row) => $row->calculation->isPreliminary()));
?>

<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Deckungsbeitrag je Veranstaltung</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">Umsatz (netto) abzüglich Personal, Fahrt, Fremdanmietung, Abnutzung und sonstiger Kosten – Veranstaltungen mit Beginn im Zeitraum.</p>
    </div>
    <div class="flex flex-wrap items-end gap-2">
        <a href="/berichte/deckungsbeitrag.csv?<?= e($query) ?>" class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">CSV-Export</a>
        <a href="/einstellungen/auswertungen" class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">Kostensätze</a>
    </div>
</div>

<form method="get" action="/berichte/deckungsbeitrag" class="mb-6 flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
    <div>
        <label for="von" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Beginn ab</label>
        <input type="date" id="von" name="von" value="<?= e($filter['from']) ?>" class="<?= $input ?>">
    </div>
    <div>
        <label for="bis" class="block text-xs font-medium text-slate-600 dark:text-slate-400">bis</label>
        <input type="date" id="bis" name="bis" value="<?= e($filter['to']) ?>" class="<?= $input ?>">
    </div>
    <div>
        <label for="kunde" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Kunde</label>
        <select id="kunde" name="kunde" class="<?= $input ?>" style="max-width:16rem">
            <option value="">Alle Kunden</option>
            <?php foreach ($customers as $customer): ?>
                <option value="<?= e($customer->id) ?>" <?= $customer->id === $filter['customerId'] ? 'selected' : '' ?>><?= e($customer->displayName()) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <label class="flex items-center gap-2 pb-2 text-sm text-slate-600 dark:text-slate-400">
        <input type="checkbox" name="abgeschlossen" value="1" <?= $filter['onlyFinished'] ? 'checked' : '' ?> class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-slate-600">
        nur abgeschlossene
    </label>
    <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Anzeigen</button>
</form>

<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
    <div class="rounded-lg border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-400 dark:text-slate-500">Umsatz (netto)</p>
        <p class="mt-1 text-2xl font-semibold text-slate-800 dark:text-slate-100"><?= $money($overview->totalRevenue()) ?> €</p>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400"><?= count($overview->rows) ?> Veranstaltung(en)</p>
    </div>
    <div class="rounded-lg border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-400 dark:text-slate-500">Kosten</p>
        <p class="mt-1 text-2xl font-semibold text-slate-800 dark:text-slate-100"><?= $money(array_sum($totals)) ?> €</p>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400"><?= e(implode(' · ', array_map(static fn (CostCategory $c) => $c->label() . ' ' . $money($totals[$c->value]), array_filter($categories, static fn (CostCategory $c) => $totals[$c->value] > 0)))) ?: 'keine' ?></p>
    </div>
    <div class="rounded-lg border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-400 dark:text-slate-500">Deckungsbeitrag</p>
        <p class="mt-1 text-2xl font-semibold <?= $marginClass($overview->totalMargin()) ?>"><?= $money($overview->totalMargin()) ?> €</p>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400"><?= e($percent($overview->totalMarginPercent())) ?> vom Umsatz<?= $preliminaryCount > 0 ? ' · ' . $preliminaryCount . ' vorläufig' : '' ?></p>
    </div>
</div>

<?php if ($overview->rows === []): ?>
    <p class="rounded-lg border border-slate-200 bg-white p-6 text-sm text-slate-500 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400">Im gewählten Zeitraum beginnen keine Veranstaltungen.</p>
<?php else: ?>
    <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
            <thead class="bg-slate-50 text-left text-xs font-medium uppercase tracking-wide text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
                <tr>
                    <th class="px-3 py-2">Veranstaltung</th>
                    <th class="px-3 py-2">Datum</th>
                    <th class="px-3 py-2 text-right">Umsatz</th>
                    <?php foreach ($categories as $category): ?>
                        <th class="px-3 py-2 text-right"><?= e($category->label()) ?></th>
                    <?php endforeach; ?>
                    <th class="px-3 py-2 text-right">DB €</th>
                    <th class="px-3 py-2 text-right">DB %</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <?php foreach ($overview->rows as $row): $calculation = $row->calculation; $costs = $row->costsByCategory(); ?>
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                        <td class="px-3 py-2">
                            <a href="/veranstaltungen/<?= e($row->rental->id) ?>#kalkulation" class="font-medium text-slate-800 hover:underline dark:text-slate-200"><?= e($row->rental->eventName) ?></a>
                            <span class="block text-xs text-slate-400 dark:text-slate-500">
                                <?= e($row->customerName ?? '') ?>
                                <?php if ($calculation->isPreliminary()): ?><span class="ml-1 rounded-full bg-amber-100 px-1.5 py-0.5 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300" title="Enthält Planwerte oder Umsatz laut Angebot">vorläufig</span><?php endif; ?>
                                <?php if ($row->hasWarnings()): ?><span class="ml-1 rounded-full bg-red-100 px-1.5 py-0.5 text-red-700 dark:bg-red-900/40 dark:text-red-300" title="Kostensatz oder Einkaufspreis fehlt">unvollständig</span><?php endif; ?>
                            </span>
                        </td>
                        <td class="whitespace-nowrap px-3 py-2 text-slate-600 dark:text-slate-400" data-sort-value="<?= e($row->rental->startDate->format('Y-m-d')) ?>"><?= e($row->rental->startDate->format('d.m.Y')) ?><?= $row->rental->endDate != $row->rental->startDate ? ' – ' . e($row->rental->endDate->format('d.m.Y')) : '' ?></td>
                        <td class="whitespace-nowrap px-3 py-2 text-right" data-sort-value="<?= e((string) $calculation->revenue->net) ?>">
                            <?= $money($calculation->revenue->net) ?>
                            <?php if ($calculation->revenue->source === 'offer'): ?><span class="block text-xs text-slate-400">laut Angebot</span><?php elseif ($calculation->revenue->source === 'none'): ?><span class="block text-xs text-slate-400">kein Umsatz</span><?php endif; ?>
                        </td>
                        <?php foreach ($categories as $category): ?>
                            <td class="whitespace-nowrap px-3 py-2 text-right text-slate-600 dark:text-slate-400" data-sort-value="<?= e((string) $costs[$category->value]) ?>"><?= $costs[$category->value] > 0 ? $money($costs[$category->value]) : '–' ?></td>
                        <?php endforeach; ?>
                        <td class="whitespace-nowrap px-3 py-2 text-right font-medium <?= $marginClass($calculation->margin()) ?>" data-sort-value="<?= e((string) $calculation->margin()) ?>"><?= $money($calculation->margin()) ?></td>
                        <td class="whitespace-nowrap px-3 py-2 text-right <?= $marginClass($calculation->margin()) ?>" data-sort-value="<?= e((string) ($calculation->marginPercent() ?? -9999)) ?>"><?= e($percent($calculation->marginPercent())) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="bg-slate-50 font-semibold dark:bg-slate-800/50">
                <tr>
                    <td class="px-3 py-2" colspan="2">Summe</td>
                    <td class="whitespace-nowrap px-3 py-2 text-right"><?= $money($overview->totalRevenue()) ?></td>
                    <?php foreach ($categories as $category): ?>
                        <td class="whitespace-nowrap px-3 py-2 text-right"><?= $money($totals[$category->value]) ?></td>
                    <?php endforeach; ?>
                    <td class="whitespace-nowrap px-3 py-2 text-right <?= $marginClass($overview->totalMargin()) ?>"><?= $money($overview->totalMargin()) ?></td>
                    <td class="whitespace-nowrap px-3 py-2 text-right <?= $marginClass($overview->totalMargin()) ?>"><?= e($percent($overview->totalMarginPercent())) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
    <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">„Vorläufig“: enthält Planwerte (z. B. noch keine Arbeitszeit erfasst, noch keine Fahrten im Fahrtenbuch, Geräte noch nicht ausgegeben) oder der Umsatz stammt aus dem Angebot. Sonstiges umfasst Schäden auf Kulanz/intern, den Wareneinsatz verkaufter Artikel und manuelle Zusatzkosten.</p>
<?php endif; ?>
