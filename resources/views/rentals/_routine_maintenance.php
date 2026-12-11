<?php
/**
 * Routine maintenance at issue (migration 208): planned units whose
 * maintenance is due (block or confirmation, depending on the template) or
 * due soon (hint only). Included by rentals/checklist.php.
 *
 * @var \App\Application\Rental\Query\RentalDetail $detail
 * @var array<string, list<array{state: \App\Application\RoutineMaintenance\UnitMaintenanceState, confirmed: bool}>> $routineMaintenanceStates
 * @var array<string, \App\Domain\InventoryNumber\InventoryNumber> $inspectionUnits planned units by id
 */

use function App\Infrastructure\Http\e;

$routineMaintenanceStates ??= [];
if ($routineMaintenanceStates === []) {
    return;
}
$rental = $detail->rental;
$blockedUnits = [];
$warnUnits = [];
$hintUnits = [];
foreach ($routineMaintenanceStates as $unitId => $entries) {
    $lines = [];
    $kind = 'hint';
    foreach ($entries as $entry) {
        $state = $entry['state'];
        if ($state->blocksIssue()) {
            $kind = 'block';
        } elseif ($state->needsConfirmation() && !$entry['confirmed'] && $kind !== 'block') {
            $kind = 'warn';
        }
        $lines[] = $state->describe() . ($entry['confirmed'] ? ' – bestätigt' : '');
    }
    $row = ['number' => $inspectionUnits[$unitId]->number ?? $unitId, 'text' => implode('; ', $lines)];
    match ($kind) {
        'block' => $blockedUnits[$unitId] = $row,
        'warn' => $warnUnits[$unitId] = $row,
        default => $hintUnits[$unitId] = $row,
    };
}
?>
<section id="routine-wartungen" class="mb-6 space-y-3 rounded-lg border <?= $blockedUnits !== [] ? 'border-red-300 bg-red-50 dark:border-red-800 dark:bg-red-950/30' : 'border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/40' ?> p-4">
    <div>
        <h2 class="text-sm font-semibold <?= $blockedUnits !== [] ? 'text-red-800 dark:text-red-300' : 'text-amber-800 dark:text-amber-300' ?>">Routine-Wartungen</h2>
        <p class="text-xs text-slate-600 dark:text-slate-400">Geplante Exemplare, deren Wartung nach Betriebsstunden, Vermietungen oder Zeit fällig oder bald fällig ist.</p>
    </div>

    <?php if ($blockedUnits !== []): ?>
        <div class="rounded-md bg-white p-3 ring-1 ring-red-300 dark:bg-slate-900 dark:ring-red-800">
            <h3 class="mb-1 text-xs font-semibold uppercase tracking-wide text-red-700 dark:text-red-300">Gesperrt bis zum Abschluss der Wartung (<?= count($blockedUnits) ?>)</h3>
            <ul class="space-y-1 text-sm">
                <?php foreach ($blockedUnits as $unitId => $row): ?>
                    <li class="text-slate-700 dark:text-slate-300"><a href="/inventurnummern/<?= e($unitId) ?>/routine-wartungen" class="font-mono hover:underline"><?= e($row['number']) ?></a> <span class="text-xs text-red-700 dark:text-red-400"><?= e($row['text']) ?></span></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($warnUnits !== []): ?>
        <form method="post" action="/veranstaltungen/<?= e($rental->id) ?>/routine-wartungen-bestaetigen" class="rounded-md bg-white p-3 dark:bg-slate-900">
            <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">
            <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-amber-800 dark:text-amber-300">Wartung fällig – Ausgabe bestätigen (<?= count($warnUnits) ?>)</h3>
            <ul class="max-h-72 space-y-1 overflow-y-auto text-sm">
                <?php foreach ($warnUnits as $unitId => $row): ?>
                    <li>
                        <label class="flex items-start gap-2 text-slate-700 dark:text-slate-300">
                            <input type="checkbox" name="unit_ids[]" value="<?= e($unitId) ?>" checked class="mt-0.5">
                            <span><span class="font-mono"><?= e($row['number']) ?></span><br><span class="text-xs text-amber-700 dark:text-amber-400"><?= e($row['text']) ?></span></span>
                        </label>
                    </li>
                <?php endforeach; ?>
            </ul>
            <button type="submit" class="mt-3 rounded-md bg-amber-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-amber-700">Ausgabe trotz fälliger Wartung bestätigen</button>
        </form>
    <?php endif; ?>

    <?php if ($hintUnits !== []): ?>
        <div class="rounded-md bg-white p-3 dark:bg-slate-900">
            <h3 class="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-400">Hinweis (<?= count($hintUnits) ?>)</h3>
            <ul class="max-h-48 space-y-1 overflow-y-auto text-sm">
                <?php foreach ($hintUnits as $unitId => $row): ?>
                    <li class="text-slate-700 dark:text-slate-300"><span class="font-mono"><?= e($row['number']) ?></span> <span class="text-xs text-slate-500 dark:text-slate-400"><?= e($row['text']) ?></span></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</section>
