<?php
/**
 * Work times of the technicians of an event (migration 203). Administrators
 * see and record the time of every confirmed/assigned technician, a
 * technician only their own. Rates and amounts are not shown here; the
 * resulting personnel costs appear in the calculation box (administrators).
 *
 * @var \App\Domain\Rental\Rental $rental
 * @var array{inputs: \App\Application\Costing\RentalCostInputs, isAdmin: bool, userId: string}|null $costBox
 */

use App\Domain\Costing\WorkTimeUnit;
use App\Infrastructure\Http\Csrf;

use function App\Infrastructure\Http\e;

$costBox ??= null;
if (!is_array($costBox)) {
    return;
}
$isAdmin = $costBox['isAdmin'];
$rows = $costBox['inputs']->rowsVisibleTo($costBox['userId'], $isAdmin);
$technicianRows = array_values(array_filter($rows, static fn (array $row) => $row['isTechnician']));
if ($rows === [] && !$isAdmin) {
    return;
}
$csrf = e(Csrf::token());
$number = static fn (string $value): string => rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',');
$input = 'rounded-md border border-slate-300 px-2 py-1 text-sm dark:border-slate-700';
?>
<section id="arbeitszeiten" class="mb-6 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
    <h2 class="mb-1 text-sm font-semibold text-slate-700 dark:text-slate-300"><?= $isAdmin ? 'Arbeitszeiten' : 'Meine Arbeitszeit' ?></h2>
    <p class="mb-3 text-xs text-slate-400 dark:text-slate-500">Tatsächlich geleistete Zeit in Stunden oder Tagen. Ohne Eintrag wird mit den geplanten Tagen gerechnet.</p>

    <?php if ($rows === []): ?>
        <p class="text-sm text-slate-500 dark:text-slate-400">Es sind noch keine Techniker bestätigt oder eingeplant.</p>
    <?php else: ?>
        <div class="divide-y divide-slate-100 dark:divide-slate-800">
            <?php foreach ($rows as $row): ?>
                <div class="py-2">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <span class="text-sm font-medium text-slate-800 dark:text-slate-200"><?= e($row['name']) ?><?= !$row['isTechnician'] ? ' <span class="text-xs font-normal text-slate-400">(nicht mehr eingeplant)</span>' : '' ?></span>
                        <span class="text-xs text-slate-400 dark:text-slate-500">
                            <?php if ($row['entries'] === []): ?>
                                geplant: <?= (int) $row['planDays'] ?> <?= e(WorkTimeUnit::Day->label((float) $row['planDays'])) ?> (noch keine Zeit erfasst)
                            <?php else: ?>
                                geplant: <?= (int) $row['planDays'] ?> <?= e(WorkTimeUnit::Day->label((float) $row['planDays'])) ?>
                            <?php endif; ?>
                        </span>
                    </div>
                    <?php if ($row['entries'] !== []): ?>
                        <ul class="mt-1 space-y-0.5 text-sm text-slate-700 dark:text-slate-300">
                            <?php foreach ($row['entries'] as $entry): ?>
                                <li class="flex flex-wrap items-center justify-between gap-2">
                                    <span>
                                        <?= $entry->workDate !== null ? e($entry->workDate->format('d.m.Y')) . ': ' : '' ?>
                                        <?= e($number($entry->quantity)) ?> <?= e($entry->unit->label((float) $entry->quantity)) ?>
                                        <?php if ($entry->note !== null): ?><span class="text-xs text-slate-400">– <?= e($entry->note) ?></span><?php endif; ?>
                                    </span>
                                    <?php if ($isAdmin || $entry->userId === $costBox['userId']): ?>
                                        <form method="post" action="/arbeitszeiten/<?= e($entry->id) ?>/loeschen" data-confirm-key="rentals.work_time.delete" data-confirm="Zeiteintrag löschen?" data-confirm-style="danger">
                                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                            <button type="submit" class="text-xs text-red-600 hover:underline dark:text-red-400">Löschen</button>
                                        </form>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($technicianRows !== []): ?>
        <form method="post" action="/veranstaltungen/<?= e($rental->id) ?>/arbeitszeiten" class="mt-3 flex flex-wrap items-end gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <?php if ($isAdmin): ?>
                <div>
                    <label for="work-time-user" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Techniker</label>
                    <select id="work-time-user" name="user_id" required class="mt-1 <?= $input ?>">
                        <?php foreach ($technicianRows as $row): ?>
                            <option value="<?= e($row['userId']) ?>"><?= e($row['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div>
                <label for="work-time-date" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Datum (optional)</label>
                <input type="date" id="work-time-date" name="work_date" value="<?= e($rental->startDate->format('Y-m-d')) ?>" class="mt-1 <?= $input ?>">
            </div>
            <div>
                <label for="work-time-quantity" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Menge</label>
                <div class="mt-1 flex gap-1">
                    <input type="text" id="work-time-quantity" name="quantity" required inputmode="decimal" placeholder="z. B. 8,5" class="w-24 <?= $input ?>">
                    <select name="unit" class="<?= $input ?>" aria-label="Einheit">
                        <option value="<?= e(WorkTimeUnit::Hour->value) ?>">Stunden</option>
                        <option value="<?= e(WorkTimeUnit::Day->value) ?>">Tage</option>
                    </select>
                </div>
            </div>
            <input type="text" name="note" maxlength="255" placeholder="Hinweis (optional)" class="<?= $input ?>" style="min-width:10rem">
            <button type="submit" class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700">Erfassen</button>
        </form>
    <?php endif; ?>
</section>
