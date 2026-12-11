<?php
/**
 * Subrental warnings on the event page (migration 199): return deadlines to
 * suppliers, material billed directly to the organizer and the shortage
 * assistant.
 *
 * @var \App\Domain\Rental\Rental $rental
 * @var array<string, mixed>|null $subrentalBox
 */

use function App\Infrastructure\Http\e;

if (!isset($subrentalBox) || $subrentalBox === null) {
    return;
}
/** @var \App\Application\Subrental\ArticleShortage[] $shortages */
$shortages = $subrentalBox['shortages'];
?>
<?php if ($subrentalBox['warnings'] !== []): ?>
    <div class="mb-6 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/30 dark:text-red-300">
        <p class="mb-1 font-semibold">Rückgabefristen an Lieferanten</p>
        <ul class="list-disc space-y-0.5 pl-5">
            <?php foreach ($subrentalBox['warnings'] as $warning): ?>
                <li><?= e($warning) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if ($subrentalBox['directBilled'] !== []): ?>
    <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-300">
        <p class="mb-1 font-semibold">Direktabrechnung durch Lieferanten</p>
        <p class="mb-1">Folgendes Material stellt der Lieferant dem Veranstalter direkt in Rechnung. Bitte nicht zusätzlich in Angebot oder Rechnung berechnen:</p>
        <ul class="list-disc space-y-0.5 pl-5">
            <?php foreach ($subrentalBox['directBilled'] as $group): ?>
                <li><strong><?= e($group['supplier']) ?>:</strong> <?= e(implode(', ', $group['lines'])) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if ($shortages !== []): ?>
    <div class="mb-6 rounded-lg border border-orange-200 bg-orange-50 p-4 text-sm text-orange-900 dark:border-orange-900 dark:bg-orange-950/30 dark:text-orange-300">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="mb-1 font-semibold">Überbuchung: Nicht genug Material im Zeitraum</p>
                <ul class="list-disc space-y-0.5 pl-5">
                    <?php foreach ($shortages as $shortage): ?>
                        <li>
                            <?= e($shortage->articleName) ?>: es fehlen <strong><?= $shortage->shortage() ?></strong>
                            <span class="text-xs">(eingeplant <?= $shortage->planned ?>, eigener Bestand <?= $shortage->own ?><?= $shortage->foreign > 0 ? ', fremd ' . $shortage->foreign : '' ?>, anderweitig verplant <?= $shortage->reservedByOthers ?>)</span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="/ueberbuchungen?<?= e(http_build_query(['von' => $rental->occupiedFrom()->format('Y-m-d'), 'bis' => $rental->occupiedUntil()->format('Y-m-d')])) ?>#rental-<?= e(rawurlencode($rental->id)) ?>" class="rounded-md border border-orange-300 px-3 py-1.5 text-sm font-medium text-orange-800 hover:bg-orange-100 dark:border-orange-800 dark:text-orange-300 dark:hover:bg-orange-950/50">Lösungen vorschlagen</a>
                <?php if ($subrentalBox['canManage']): ?>
                    <a href="/fremdanmietungen/neu?veranstaltung=<?= e($rental->id) ?>&amp;fehlmengen=1" class="rounded-md bg-orange-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-orange-700">Fehlmengen fremd anmieten</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>
