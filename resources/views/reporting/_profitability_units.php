<?php
/**
 * Units of an article in the article profitability (migration 204): used in
 * the report (expandable per article) and in the amortisation box of the
 * article page. Sold and retired units are greyed out.
 *
 * @var \App\Application\Costing\Profitability\ArticleProfitability $profitabilityRow
 * @var bool|null $compactUnits narrow variant (article page): only amortisation and utilisation
 */

use function App\Infrastructure\Http\e;

$compactUnits ??= false;
$unitMoney = static fn (?float $value): string => $value !== null ? number_format($value, 2, ',', '.') . ' €' : '–';
$unitPercent = static fn (?float $value, int $decimals = 0): string => $value !== null ? number_format($value * 100, $decimals, ',', '.') . ' %' : '–';
?>
<table class="min-w-full text-xs" data-no-sort>
    <thead class="text-left text-slate-500 dark:text-slate-400">
        <tr>
            <th class="py-1 pr-2 font-medium">Inventurnummer</th>
            <?php if (!$compactUnits): ?><th class="py-1 pr-2 text-right font-medium">EK</th><?php endif; ?>
            <?php if (!$compactUnits): ?><th class="py-1 pr-2 text-right font-medium">Reparaturen</th><?php endif; ?>
            <?php if (!$compactUnits): ?><th class="py-1 pr-2 text-right font-medium">Erlös</th><?php endif; ?>
            <th class="py-1 pr-2 text-right font-medium">Amortisation</th>
            <th class="py-1 pr-2 text-right font-medium">Auslastung</th>
            <?php if (!$compactUnits): ?><th class="py-1 pr-2 text-right font-medium">Vermietungen</th><?php endif; ?>
            <?php if (!$compactUnits): ?><th class="py-1 text-right font-medium">RMA-Tage</th><?php endif; ?>
        </tr>
    </thead>
    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
        <?php foreach ($profitabilityRow->units as $unit): $unitAmortisation = $unit->amortisation(); $forecast = $unitAmortisation->forecastMonths(); ?>
            <tr class="<?= $unit->isActive() ? 'text-slate-700 dark:text-slate-300' : 'text-slate-400 dark:text-slate-600' ?>">
                <td class="py-1 pr-2 whitespace-nowrap">
                    <?= e($unit->number) ?>
                    <?php if (!$unit->isActive()): ?><span class="<?= $compactUnits ? 'block' : 'ml-1' ?>"><?= e($unit->statusLabel()) ?><?= $unit->statusDate !== null ? ' ' . e((new DateTimeImmutable($unit->statusDate))->format('d.m.Y')) : '' ?></span><?php endif; ?>
                </td>
                <?php if (!$compactUnits): ?><td class="py-1 pr-2 text-right whitespace-nowrap"><?= $unit->purchasePrice !== null ? $unitMoney($unit->purchasePrice) : '<span class="text-amber-600">fehlt</span>' ?></td><?php endif; ?>
                <?php if (!$compactUnits): ?><td class="py-1 pr-2 text-right whitespace-nowrap"><?= $unit->repairCosts > 0 ? $unitMoney($unit->repairCosts) : '–' ?></td><?php endif; ?>
                <?php if (!$compactUnits): ?>
                <td class="py-1 pr-2 text-right whitespace-nowrap">
                    <?= $unitMoney($unit->revenue) ?>
                    <?php if ($unit->saleProceeds > 0): ?><span class="block">+ Verkauf <?= $unitMoney($unit->saleProceeds) ?></span><?php endif; ?>
                </td>
                <?php endif; ?>
                <td class="py-1 pr-2 text-right whitespace-nowrap">
                    <?php if ($unitAmortisation->isAmortised()): ?>
                        <span class="text-emerald-700 dark:text-emerald-400">✓ <?= $unitPercent($unitAmortisation->progress()) ?></span>
                    <?php else: ?>
                        <?= $unitPercent($unitAmortisation->progress()) ?>
                        <?php if ($forecast !== null): ?><span class="block text-slate-400">noch ca. <?= $forecast ?> Mon.</span><?php endif; ?>
                    <?php endif; ?>
                </td>
                <td class="py-1 pr-2 text-right whitespace-nowrap"><?= $unitPercent($unit->utilisation(), 1) ?></td>
                <?php if (!$compactUnits): ?><td class="py-1 pr-2 text-right whitespace-nowrap"><?= $unit->rentals ?></td><?php endif; ?>
                <?php if (!$compactUnits): ?><td class="py-1 text-right whitespace-nowrap"><?= $unit->rmaDays > 0 ? $unit->rmaDays : '–' ?></td><?php endif; ?>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
