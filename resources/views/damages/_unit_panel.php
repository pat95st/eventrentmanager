<?php
/**
 * Damages and retirement of a unit (migration 192), included on the unit page
 * (inventory-numbers/show.php).
 *
 * @var \App\Domain\InventoryNumber\InventoryNumber $inv
 */

use function App\Infrastructure\Http\e;

$unitDamages = \App\Infrastructure\Http\DamageLookup::forInventoryNumber($inv->id);
$blockingDamages = \App\Infrastructure\Http\DamageLookup::blockingDamages($inv->id);
$csrfToken = \App\Infrastructure\Http\Csrf::token();
?>
<div class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
    <div class="mb-2 flex items-center justify-between gap-2">
        <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300">Schäden</h2>
        <a href="/schaeden/neu?inventurnummer=<?= e($inv->id) ?>" class="text-xs font-medium text-brand-700 hover:underline dark:text-brand-400">+ Schaden melden</a>
    </div>
    <?php if ($blockingDamages !== []): ?>
        <p class="mb-2 rounded-md bg-red-50 px-3 py-2 text-xs text-red-800 dark:bg-red-950/40 dark:text-red-300">Für die Vermietung gesperrt wegen „<?= e($blockingDamages[0]->title) ?>“.</p>
    <?php endif; ?>
    <?php if ($unitDamages === []): ?>
        <p class="text-slate-500 dark:text-slate-400">Keine Schäden erfasst.</p>
    <?php else: ?>
        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
            <?php foreach (array_slice($unitDamages, 0, 10) as $unitDamage): ?>
                <li class="flex items-center justify-between gap-2 py-1.5">
                    <a href="/schaeden/<?= e($unitDamage->id) ?>" class="truncate text-brand-700 hover:underline dark:text-brand-400"><?= e($unitDamage->title) ?></a>
                    <span class="shrink-0 text-xs text-slate-500"><?= e($unitDamage->reportedAt->format('d.m.Y')) ?> · <?= e($unitDamage->status->label()) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if (count($unitDamages) > 10): ?>
            <a href="/schaeden?status=alle&amp;q=<?= e(rawurlencode($inv->number)) ?>" class="mt-1 block text-xs text-brand-700 hover:underline dark:text-brand-400">Alle <?= count($unitDamages) ?> Schäden</a>
        <?php endif; ?>
    <?php endif; ?>

    <div class="mt-3 border-t border-slate-100 pt-3 dark:border-slate-800">
        <?php if ($inv->isRetired()): ?>
            <p class="mb-2 text-red-700 dark:text-red-400">Ausgemustert am <?= e($inv->retiredAt?->format('d.m.Y') ?? '') ?><?= $inv->retirementType !== null ? ' (' . e($inv->retirementType->label()) . ')' : '' ?><?= $inv->retiredReason !== null ? ': ' . e($inv->retiredReason) : '' ?></p>
            <form method="post" action="/inventurnummern/<?= e($inv->id) ?>/ausmusterung-aufheben">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <button type="submit" class="text-xs font-medium text-brand-700 hover:underline dark:text-brand-400">Ausmusterung aufheben</button>
            </form>
        <?php else: ?>
            <details>
                <summary class="cursor-pointer text-xs font-medium text-slate-600 dark:text-slate-400">Exemplar ausmustern</summary>
                <form method="post" action="/inventurnummern/<?= e($inv->id) ?>/ausmustern" class="mt-2 space-y-2" data-confirm-key="inventory.retire" data-confirm-style="danger" data-confirm="Exemplar wirklich ausmustern? Es steht dann nicht mehr für die Vermietung zur Verfügung.">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="date" name="retired_at" value="<?= e((new DateTimeImmutable('today'))->format('Y-m-d')) ?>" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
                    <select name="retirement_type" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700" aria-label="Abgangsart">
                        <?php foreach (\App\Domain\InventoryNumber\RetirementType::all() as $retirementTypeOption): ?>
                            <option value="<?= e($retirementTypeOption->value) ?>" <?= $retirementTypeOption === \App\Domain\InventoryNumber\RetirementType::Sonstiges ? 'selected' : '' ?>><?= e($retirementTypeOption->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" name="retired_reason" maxlength="500" placeholder="Grund, z. B. Totalschaden, verschrottet" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
                    <button type="submit" class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Ausmustern</button>
                </form>
            </details>
        <?php endif; ?>
    </div>
</div>
