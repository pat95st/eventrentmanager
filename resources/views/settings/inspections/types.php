<?php
/** @var \App\Domain\Inspection\InspectionType[] $types */
/** @var \App\Domain\Inspection\InspectionRegulation[] $regulations */
/** @var \App\Domain\Inspection\InspectionRight[] $rights */

use App\Domain\Inspection\InspectionType;
use App\Infrastructure\Http\Csrf;
use function App\Infrastructure\Http\e;

$regulationCodes = [];
foreach ($regulations as $regulation) {
    $regulationCodes[$regulation->id] = $regulation->code;
}
?>
<div class="mb-6">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Prüfungstypen</h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">Welche Prüfungen es gibt, welche Werte dabei erfasst werden, wie oft geprüft wird und was bei einer nicht bestandenen Prüfung passiert. Zugeordnet werden die Prüfungen im Artikel.</p>
</div>

<div class="mb-6 overflow-hidden rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <?php if ($types === []): ?>
        <p class="py-8 text-center text-sm text-slate-500 dark:text-slate-400">Noch keine Prüfungstypen angelegt.</p>
    <?php else: ?>
        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
            <?php foreach ($types as $type): ?>
                <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <div>
                        <a href="/einstellungen/pruefungen/typen/<?= e($type->id) ?>" class="text-sm font-medium text-brand-700 hover:underline dark:text-brand-400"><?= e($type->name) ?></a>
                        <?php if (!$type->isActive): ?><span class="ml-2 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-500 dark:bg-slate-800 dark:text-slate-400">deaktiviert</span><?php endif; ?>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            <?= e(InspectionType::formatInterval($type->intervalMonths)) ?> · <?= count($type->activeFields()) ?> Prüfwerte
                            <?php $codes = array_filter(array_map(static fn ($id) => $regulationCodes[$id] ?? null, $type->regulationIds)); ?>
                            <?php if ($codes !== []): ?> · <?= e(implode(', ', $codes)) ?><?php endif; ?>
                        </p>
                    </div>
                    <a href="/einstellungen/pruefungen/typen/<?= e($type->id) ?>" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Bearbeiten</a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>

<div class="rounded-lg border border-dashed border-slate-300 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
    <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Neuer Prüfungstyp</h2>
    <form method="post" action="/einstellungen/pruefungen/typen">
        <input type="hidden" name="csrf_token" value="<?= e(Csrf::token()) ?>">
        <?php $formType = null; require __DIR__ . '/_type_fields.php'; ?>
        <div class="mt-4 text-right">
            <button type="submit" class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700">Prüfungstyp anlegen</button>
        </div>
    </form>
</div>
