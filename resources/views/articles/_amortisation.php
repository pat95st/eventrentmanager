<?php
/**
 * Amortisation box of the article page (migration 204, administrators only):
 * summary of the article profitability with the units expandable.
 *
 * @var \App\Application\Costing\Profitability\ArticleProfitability|null $profitability
 * @var DateTimeImmutable|null $profitabilityToday
 */

use App\Infrastructure\Http\Controllers\ArticleProfitabilityController;

use function App\Infrastructure\Http\e;

$profitability ??= null;
if ($profitability === null) {
    return;
}
$boxAmortisation = $profitability->amortisation();
$boxProgress = $boxAmortisation->progress();
$boxForecast = $boxAmortisation->forecastMonths();
$boxUtilisation = $profitability->utilisation();
$boxDays = $profitability->daysSinceLastRental($profitabilityToday ?? new DateTimeImmutable('today'));
$boxMoney = static fn (float $value): string => number_format($value, 2, ',', '.') . ' €';
$boxRecommendation = ArticleProfitabilityController::recommendation($profitability);
?>
<div id="amortisation" class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
    <div class="mb-2 flex items-center justify-between gap-2">
        <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300">Amortisation</h2>
        <a href="/berichte/artikel-rentabilitaet" class="text-xs text-brand-700 hover:underline dark:text-brand-400">Alle Artikel</a>
    </div>
    <?php if ($boxProgress !== null): ?>
        <div class="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
            <div class="h-full <?= $boxAmortisation->isAmortised() ? 'bg-emerald-500' : 'bg-brand-500' ?>" style="width: <?= (int) round(min(1.0, $boxProgress) * 100) ?>%"></div>
        </div>
        <p class="mt-1 text-sm <?= $boxAmortisation->isAmortised() ? 'font-medium text-emerald-700 dark:text-emerald-400' : 'text-slate-700 dark:text-slate-300' ?>">
            <?= number_format($boxProgress * 100, 0, ',', '.') ?> % <?= $boxAmortisation->isAmortised() ? '– amortisiert' : 'amortisiert' ?>
            <?php if ($boxForecast !== null): ?><span class="text-xs font-normal text-slate-500 dark:text-slate-400">· voraussichtlich in ca. <?= $boxForecast ?> Monaten</span><?php endif; ?>
        </p>
    <?php else: ?>
        <p class="text-slate-500 dark:text-slate-400">Ohne Einkaufspreis keine Amortisation berechenbar.</p>
    <?php endif; ?>
    <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
        <dt class="text-slate-500 dark:text-slate-400">Einkauf + Reparaturen</dt>
        <dd class="text-right text-slate-700 dark:text-slate-300"><?= $boxMoney($profitability->purchaseTotal() + $profitability->repairCosts()) ?></dd>
        <dt class="text-slate-500 dark:text-slate-400">Erlös (Miete + Verkauf)</dt>
        <dd class="text-right text-slate-700 dark:text-slate-300"><?= $boxMoney($profitability->revenue() + $profitability->saleProceeds()) ?></dd>
        <dt class="text-slate-500 dark:text-slate-400">Auslastung (<?= e($profitabilityPeriodLabel ?? '12 Monate') ?>)</dt>
        <dd class="text-right text-slate-700 dark:text-slate-300"><?= $boxUtilisation !== null ? number_format($boxUtilisation * 100, 1, ',', '.') . ' %' : '–' ?> · <?= $profitability->rentals ?> Vermietung(en)</dd>
        <dt class="text-slate-500 dark:text-slate-400">Zuletzt vermietet</dt>
        <dd class="text-right text-slate-700 dark:text-slate-300"><?= $boxDays !== null ? 'vor ' . $boxDays . ' Tag' . ($boxDays === 1 ? '' : 'en') : 'nie' ?></dd>
        <?php if ($profitability->subrentalCost > 0): ?>
            <dt class="text-slate-500 dark:text-slate-400">Fremdanmietung</dt>
            <dd class="text-right text-slate-700 dark:text-slate-300"><?= $boxMoney($profitability->subrentalCost) ?></dd>
        <?php endif; ?>
    </dl>
    <?php if ($boxRecommendation !== ''): ?>
        <p class="mt-3 rounded-md px-2 py-1 text-xs <?= $profitability->buyCandidate ? 'bg-brand-50 text-brand-800 dark:bg-brand-900/30 dark:text-brand-300' : 'bg-amber-50 text-amber-800 dark:bg-amber-900/30 dark:text-amber-300' ?>"><?= e($boxRecommendation) ?></p>
    <?php endif; ?>
    <?php if ($profitability->units !== []): ?>
        <details class="mt-3">
            <summary class="cursor-pointer text-xs text-brand-700 dark:text-brand-400">Je Gerät (<?= $profitability->unitCount() ?>)</summary>
            <div class="mt-2 overflow-x-auto">
                <?php $profitabilityRow = $profitability; $compactUnits = true; require __DIR__ . '/../reporting/_profitability_units.php'; ?>
            </div>
        </details>
    <?php endif; ?>
</div>
