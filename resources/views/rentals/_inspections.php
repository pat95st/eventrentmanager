<?php
/**
 * Inspections at issue (migration 190): planned units without a valid
 * inspection, collective confirmation of warnings and release of blocked
 * units by an administrator. Included by rentals/checklist.php.
 *
 * @var \App\Application\Rental\Query\RentalDetail $detail
 * @var array<string, \App\Application\Inspection\UnitInspectionState[]> $inspectionStates
 * @var array<string, \App\Domain\InventoryNumber\InventoryNumber> $inspectionUnits
 * @var string $inspectionFocusUnit
 * @var bool $canReleaseInspections
 */

use App\Application\Inspection\UnitInspectionState;
use App\Domain\Inspection\InspectionReleaseScope;
use App\Domain\Inspection\UnitInspectionIssue;
use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\t;

$inspectionStates ??= [];
if ($inspectionStates === []) {
    return;
}
$inspectionUnits ??= [];
$inspectionFocusUnit ??= '';
$canReleaseInspections ??= false;
$rental = $detail->rental;
$csrf = \App\Infrastructure\Http\Csrf::token();

$articleNames = [];
foreach ($detail->items as $entry) {
    $articleNames[$entry->article->id] = $entry->displayName();
}
$blocked = [];
$warn = [];
$done = [];
foreach ($inspectionStates as $unitId => $states) {
    if (array_filter($states, static fn (UnitInspectionState $s) => $s->blocksIssue()) !== []) {
        $blocked[$unitId] = $states;
    } elseif (array_filter($states, static fn (UnitInspectionState $s) => $s->needsConfirmation()) !== []) {
        $warn[$unitId] = $states;
    } else {
        $done[$unitId] = $states;
    }
}
$describe = static function (array $states): string {
    return implode('; ', array_map(static function (UnitInspectionState $s): string {
        $text = $s->type->name . ': ' . ($s->issue?->label() ?? '');
        if ($s->dueDate() !== null && $s->issue !== UnitInspectionIssue::Failed && $s->issue !== UnitInspectionIssue::Missing) {
            $text .= ' (' . $s->dueDate()->format('d.m.Y') . ')';
        }
        if ($s->activeRelease !== null) {
            $text .= ' – freigegeben ' . $s->activeRelease->describe();
        } elseif ($s->confirmed) {
            $text .= ' – bestätigt';
        }

        return $text;
    }, $states));
};
$hasFailed = static fn (array $states): bool => array_filter($states, static fn (UnitInspectionState $s) => $s->issue === UnitInspectionIssue::Failed) !== [];
$unitLabel = static function (string $unitId) use ($inspectionUnits, $articleNames): array {
    $unit = $inspectionUnits[$unitId] ?? null;

    return [$unit?->number ?? $unitId, $unit !== null ? ($articleNames[$unit->articleId] ?? '') : ''];
};
$releaseFields = static function () use ($csrf): void { ?>
    <fieldset class="flex flex-wrap items-center gap-3 text-sm text-slate-700 dark:text-slate-300">
        <legend class="mb-1 text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('rentals.checklist.inspections_release_scope')) ?></legend>
        <label class="flex items-center gap-1.5"><input type="radio" name="scope" value="<?= e(InspectionReleaseScope::Rental->value) ?>" checked> <?= e(InspectionReleaseScope::Rental->label()) ?></label>
        <label class="flex items-center gap-1.5"><input type="radio" name="scope" value="<?= e(InspectionReleaseScope::UntilDate->value) ?>"> bis</label>
        <input type="date" name="valid_until" min="<?= e((new DateTimeImmutable('today'))->format('Y-m-d')) ?>" class="rounded-md border border-slate-300 px-2 py-1 text-sm dark:border-slate-700">
        <label class="flex items-center gap-1.5"><input type="radio" name="scope" value="<?= e(InspectionReleaseScope::UntilNextInspection->value) ?>"> <?= e(InspectionReleaseScope::UntilNextInspection->label()) ?></label>
    </fieldset>
    <textarea name="reason" rows="2" required placeholder="<?= e(t('rentals.checklist.inspections_release_reason')) ?>" class="mt-2 w-full rounded-md border border-slate-300 px-3 py-2 text-sm dark:border-slate-700"></textarea>
<?php };
?>
<section id="pruefungen" class="mb-6 space-y-4 rounded-lg border <?= $blocked !== [] ? 'border-red-300 bg-red-50 dark:border-red-800 dark:bg-red-950/30' : 'border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/40' ?> p-4">
    <div>
        <h2 class="text-sm font-semibold <?= $blocked !== [] ? 'text-red-800 dark:text-red-300' : 'text-amber-800 dark:text-amber-300' ?>"><?= e(t('rentals.checklist.inspections_heading', ['count' => (string) (count($blocked) + count($warn))])) ?></h2>
        <p class="text-xs text-slate-600 dark:text-slate-400"><?= e(t('rentals.checklist.inspections_hint', ['date' => $rental->endDate->format('d.m.Y')])) ?></p>
    </div>

    <?php if ($warn !== []): ?>
        <form method="post" action="/veranstaltungen/<?= e($rental->id) ?>/pruefungen-bestaetigen" class="rounded-md bg-white p-3 dark:bg-slate-900">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-amber-800 dark:text-amber-300"><?= e(t('rentals.checklist.inspections_warn_section')) ?> (<?= count($warn) ?>)</h3>
            <ul class="max-h-72 space-y-1 overflow-y-auto text-sm">
                <?php foreach ($warn as $unitId => $states): ?>
                    <?php [$number, $articleName] = $unitLabel($unitId); ?>
                    <li>
                        <label class="flex items-start gap-2 text-slate-700 dark:text-slate-300">
                            <input type="checkbox" name="unit_ids[]" value="<?= e($unitId) ?>" checked class="mt-0.5">
                            <span><span class="font-mono"><?= e($number) ?></span> <span class="text-xs text-slate-500 dark:text-slate-400"><?= e($articleName) ?></span><br><span class="text-xs text-amber-700 dark:text-amber-400"><?= e($describe($states)) ?></span></span>
                        </label>
                    </li>
                <?php endforeach; ?>
            </ul>
            <label class="mt-3 flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
                <input type="checkbox" required class="mt-0.5 h-4 w-4 rounded border-slate-300 dark:border-slate-700">
                <?= e(t('rentals.checklist.inspections_confirm_checkbox')) ?>
            </label>
            <button type="submit" class="mt-3 rounded-md bg-amber-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-amber-700"><?= e(t('rentals.checklist.inspections_confirm_all')) ?></button>
        </form>
    <?php endif; ?>

    <?php if ($blocked !== []): ?>
        <div class="rounded-md bg-white p-3 ring-1 ring-red-300 dark:bg-slate-900 dark:ring-red-800">
            <h3 class="mb-1 text-xs font-semibold uppercase tracking-wide text-red-700 dark:text-red-300"><?= e(t('rentals.checklist.inspections_block_section')) ?> (<?= count($blocked) ?>)</h3>
            <p class="mb-2 text-xs text-red-700 dark:text-red-400"><?= e(t('rentals.checklist.inspections_block_hint')) ?></p>
            <?php if ($canReleaseInspections): ?>
                <form method="post" action="/veranstaltungen/<?= e($rental->id) ?>/pruefungen-freigeben" data-confirm-key="inspections.release" data-confirm="<?= e((array_filter($blocked, $hasFailed) !== [] ? t('rentals.checklist.inspections_release_failed_warning') . ' ' : '') . t('rentals.checklist.inspections_release_all') . '?') ?>" data-confirm-style="danger">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <?php endif; ?>
            <ul class="max-h-72 space-y-1 overflow-y-auto text-sm">
                <?php foreach ($blocked as $unitId => $states): ?>
                    <?php [$number, $articleName] = $unitLabel($unitId); $failed = $hasFailed($states); ?>
                    <li class="flex items-start gap-2 text-slate-700 dark:text-slate-300">
                        <?php if ($canReleaseInspections): ?><input type="checkbox" name="unit_ids[]" value="<?= e($unitId) ?>" checked class="mt-0.5"><?php endif; ?>
                        <span><span class="font-mono"><?= e($number) ?></span> <span class="text-xs text-slate-500 dark:text-slate-400"><?= e($articleName) ?></span><br><span class="text-xs <?= $failed ? 'font-semibold text-red-700 dark:text-red-400' : 'text-red-600 dark:text-red-400' ?>"><?= e($describe($states)) ?></span></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($canReleaseInspections): ?>
                    <?php if (array_filter($blocked, $hasFailed) !== []): ?>
                        <p class="mt-3 text-xs font-semibold text-red-700 dark:text-red-300"><?= e(t('rentals.checklist.inspections_release_failed_warning')) ?></p>
                    <?php endif; ?>
                    <div class="mt-3"><?php $releaseFields(); ?></div>
                    <button type="submit" class="mt-3 rounded-md bg-red-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-red-700"><?= e(t('rentals.checklist.inspections_release_all')) ?></button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($done !== []): ?>
        <details class="rounded-md bg-white p-3 text-sm dark:bg-slate-900">
            <summary class="cursor-pointer text-xs font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-400"><?= e(t('rentals.checklist.inspections_confirmed_section')) ?> (<?= count($done) ?>)</summary>
            <ul class="mt-2 space-y-1">
                <?php foreach ($done as $unitId => $states): ?>
                    <?php [$number, $articleName] = $unitLabel($unitId); ?>
                    <li class="text-slate-700 dark:text-slate-300"><span class="font-mono"><?= e($number) ?></span> <span class="text-xs text-slate-500 dark:text-slate-400"><?= e($articleName) ?> · <?= e($describe($states)) ?></span></li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>
</section>

<?php if ($inspectionFocusUnit !== '' && (isset($warn[$inspectionFocusUnit]) || isset($blocked[$inspectionFocusUnit]))): ?>
    <?php [$focusNumber, $focusArticle] = $unitLabel($inspectionFocusUnit); $focusStates = $warn[$inspectionFocusUnit] ?? $blocked[$inspectionFocusUnit]; $focusBlocked = isset($blocked[$inspectionFocusUnit]); ?>
    <dialog id="inspection-focus-dialog" class="modal-panel w-full max-w-md rounded-lg border border-slate-200 p-0 backdrop:bg-black/40 dark:border-slate-700 dark:bg-slate-900">
        <form method="post" action="/veranstaltungen/<?= e($rental->id) ?>/<?= $focusBlocked ? 'pruefungen-freigeben' : 'pruefungen-bestaetigen' ?>" class="p-4" <?= $focusBlocked ? 'data-confirm-key="inspections.release" data-confirm="' . e(t('rentals.checklist.inspections_single_release')) . '?" data-confirm-style="danger"' : '' ?>>
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="unit_ids[]" value="<?= e($inspectionFocusUnit) ?>">
            <input type="hidden" name="issue_unit" value="<?= e($inspectionFocusUnit) ?>">
            <h3 class="mb-1 text-sm font-semibold text-slate-800 dark:text-slate-200"><?= e(t('rentals.checklist.inspections_single_title', ['number' => $focusNumber])) ?></h3>
            <p class="mb-2 text-xs text-slate-500 dark:text-slate-400"><?= e($focusArticle) ?></p>
            <p class="mb-3 text-sm <?= $focusBlocked ? 'font-semibold text-red-700 dark:text-red-400' : 'text-amber-800 dark:text-amber-300' ?>"><?= e($describe($focusStates)) ?></p>
            <?php if ($focusBlocked && !$canReleaseInspections): ?>
                <p class="mb-3 text-sm text-red-700 dark:text-red-400"><?= e(t('rentals.checklist.inspections_block_hint')) ?></p>
            <?php elseif ($focusBlocked): ?>
                <?php if ($hasFailed($focusStates)): ?><p class="mb-2 text-xs font-semibold text-red-700 dark:text-red-300"><?= e(t('rentals.checklist.inspections_release_failed_warning')) ?></p><?php endif; ?>
                <div class="mb-3"><?php $releaseFields(); ?></div>
            <?php else: ?>
                <label class="mb-3 flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
                    <input type="checkbox" required class="mt-0.5 h-4 w-4 rounded border-slate-300 dark:border-slate-700">
                    <?= e(t('rentals.checklist.inspections_confirm_checkbox')) ?>
                </label>
            <?php endif; ?>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('inspection-focus-dialog').close()" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"><?= e(t('common.cancel')) ?></button>
                <?php if (!$focusBlocked || $canReleaseInspections): ?>
                    <button type="submit" class="rounded-md <?= $focusBlocked ? 'bg-red-600 hover:bg-red-700' : 'bg-amber-600 hover:bg-amber-700' ?> px-3 py-1.5 text-sm font-medium text-white"><?= e($focusBlocked ? t('rentals.checklist.inspections_single_release') : t('rentals.checklist.inspections_single_confirm')) ?></button>
                <?php endif; ?>
            </div>
        </form>
    </dialog>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var dialog = document.getElementById('inspection-focus-dialog');
            if (dialog && typeof dialog.showModal === 'function') { dialog.showModal(); }
        });
    </script>
<?php endif; ?>
