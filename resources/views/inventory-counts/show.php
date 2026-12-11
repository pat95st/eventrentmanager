<?php
/**
 * Target/actual reconciliation of an inventory count (live while open, frozen once closed).
 *
 * @var \App\Application\InventoryCount\Query\InventoryCountDetail $detail
 * @var bool $canRetire
 */

use App\Application\InventoryCount\Command\ResolveInventoryCountItems;
use App\Domain\InventoryCount\InventoryCountItem;
use App\Domain\InventoryCount\InventoryCountItemCategory as Category;
use App\Domain\InventoryCount\InventoryUnitSnapshot;
use App\Infrastructure\Http\Csrf;
use function App\Infrastructure\Http\e;

$count = $detail->count;
$csrf = Csrf::token();
$counts = $detail->counts();
$cutoff = $detail->cutoff();
$closed = $count->isClosed();
$btn = 'rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800';
$resolutionLabels = [
    InventoryCountItem::RESOLVED_WRITTEN_OFF => 'als verloren ausgebucht',
    InventoryCountItem::RESOLVED_RELOCATED => 'umgebucht',
    InventoryCountItem::RESOLVED_ASSIGNED => 'Lager zugeordnet',
    InventoryCountItem::RESOLVED_REINSTATED => 'Ausmusterung storniert',
];
$hints = [
    Category::Missing->value => 'Im Soll-Bestand dieses Lagers, aber nicht gescannt. Exemplare, die seit mehr als ' . $count->notSeenMonths . ' Monaten nicht gesehen wurden, sind zum Ausbuchen vorausgewählt.',
    Category::WrongLocation->value => 'Hier gescannt, gehören laut System aber in ein anderes Lager.',
    Category::NoWarehouse->value => 'Hier gescannt, haben aber noch kein Soll-Lager.',
    Category::Reappeared->value => 'Ausgemusterte Exemplare, die gescannt wurden.',
    Category::Inconsistent->value => 'Gescannt, obwohl sie laut System ausgegeben, in Reparatur oder verkauft sind – Ausgabe/Rückgabe prüfen.',
    Category::Unknown->value => 'Codes, die keinem Exemplar zugeordnet werden konnten.',
    Category::ExpectedAbsent->value => 'Nicht gescannt, aber laut System ausgegeben oder in Reparatur – zählen nicht als fehlend.',
    Category::Found->value => 'Am richtigen Ort gescannt.',
];
// Which action a category offers once the count is closed.
$actions = [
    Category::Missing->value => $canRetire ? ResolveInventoryCountItems::ACTION_WRITE_OFF : null,
    Category::WrongLocation->value => ResolveInventoryCountItems::ACTION_RELOCATE,
    Category::NoWarehouse->value => ResolveInventoryCountItems::ACTION_RELOCATE,
    Category::Reappeared->value => $canRetire ? ResolveInventoryCountItems::ACTION_REINSTATE : null,
];
$tone = static fn (Category $c): string => match ($c) {
    Category::Missing, Category::Reappeared => 'border-red-200 dark:border-red-900',
    Category::WrongLocation, Category::NoWarehouse, Category::Inconsistent, Category::Unknown => 'border-amber-200 dark:border-amber-900',
    default => 'border-slate-200 dark:border-slate-800',
};
?>

<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <a href="/inventuren" class="text-sm text-slate-500 hover:underline dark:text-slate-400">&larr; Inventur</a>
        <h1 class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100">Inventur <?= e($count->warehouseName) ?></h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">
            <?= e($count->status->label()) ?> ·
            gestartet <?= e($count->startedAt->format('d.m.Y H:i')) ?><?= $count->startedByName !== null ? ' von ' . e($count->startedByName) : '' ?>
            <?php if ($count->closedAt !== null): ?>
                · <?= $closed ? 'abgeschlossen' : 'abgebrochen' ?> <?= e($count->closedAt->format('d.m.Y H:i')) ?><?= $count->closedByName !== null ? ' von ' . e($count->closedByName) : '' ?>
            <?php endif; ?>
            · <?= $detail->scanCount ?> Scans<?= $detail->scannerNames !== [] ? ' (' . e(implode(', ', $detail->scannerNames)) . ')' : '' ?>
        </p>
        <?php if ($count->note !== null): ?><p class="text-sm text-slate-600 dark:text-slate-400"><?= e($count->note) ?></p><?php endif; ?>
    </div>
    <div class="flex flex-wrap gap-2">
        <?php if ($count->isOpen()): ?>
            <a href="/inventuren/<?= e($count->id) ?>/erfassen" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Weiter erfassen</a>
            <form method="post" action="/inventuren/<?= e($count->id) ?>/abschliessen" data-confirm-key="inventory_count.close" data-confirm="Inventur abschließen? Der Soll-Ist-Abgleich wird festgeschrieben, danach kann nicht mehr erfasst werden.">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <button type="submit" class="<?= $btn ?>">Abschließen</button>
            </form>
            <form method="post" action="/inventuren/<?= e($count->id) ?>/abbrechen" data-confirm-key="inventory_count.cancel" data-confirm="Inventur abbrechen? Die Scans bleiben gespeichert, es wird aber kein Abgleich festgeschrieben." data-confirm-style="danger">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <button type="submit" class="<?= $btn ?>">Abbrechen</button>
            </form>
        <?php endif; ?>
        <?php if (!$count->isOpen() || $detail->items !== []): ?>
            <a href="/inventuren/<?= e($count->id) ?>/protokoll.csv" class="<?= $btn ?>">CSV</a>
            <a href="/inventuren/<?= e($count->id) ?>/drucken" target="_blank" rel="noopener" class="<?= $btn ?>">Drucken</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($detail->live): ?>
    <p class="mb-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-800">Zwischenstand: Der Abgleich wird bis zum Abschluss laufend neu berechnet. Ausbuchen und Umbuchen sind erst nach dem Abschluss möglich.</p>
<?php elseif (!$closed): ?>
    <p class="mb-4 rounded-md bg-slate-50 px-3 py-2 text-sm text-slate-600 ring-1 ring-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-700">Diese Inventur wurde abgebrochen; es gibt keinen Abgleich.</p>
<?php endif; ?>

<?php if ($detail->items !== []): ?>
<div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
    <?php foreach ([Category::Found, Category::Missing, Category::WrongLocation, Category::ExpectedAbsent] as $tile): ?>
        <a href="#kat-<?= e($tile->value) ?>" class="rounded-lg border border-slate-200 bg-white p-4 hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:hover:bg-slate-800">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-400 dark:text-slate-500"><?= e($tile->label()) ?></p>
            <p class="mt-1 text-2xl font-semibold text-slate-800 dark:text-slate-100"><?= $counts[$tile->value] ?></p>
        </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php foreach (Category::ordered() as $category): ?>
    <?php $items = $detail->itemsIn($category); if ($items === []) { continue; } ?>
    <?php $action = $closed ? ($actions[$category->value] ?? null) : null; ?>
    <?php $openItems = array_filter($items, static fn (InventoryCountItem $i) => !$i->isResolved() && $i->inventoryNumberId !== null); ?>
    <details id="kat-<?= e($category->value) ?>" class="mb-4 rounded-lg border bg-white dark:bg-slate-900 <?= $tone($category) ?>" <?= $category === Category::Found || $category === Category::ExpectedAbsent ? '' : 'open' ?>>
        <summary class="cursor-pointer px-4 py-3 text-sm font-semibold text-slate-800 dark:text-slate-200">
            <?= e($category->label()) ?> (<?= count($items) ?>)
            <span class="block text-xs font-normal text-slate-500 dark:text-slate-400"><?= e($hints[$category->value]) ?></span>
        </summary>
        <form method="post" action="/inventuren/<?= e($count->id) ?>/erledigen"
              <?php if ($action === ResolveInventoryCountItems::ACTION_WRITE_OFF): ?>data-confirm-key="inventory_count.write_off" data-confirm="Ausgewählte Exemplare als verloren ausbuchen? Sie werden ausgemustert und ab dem Abgangsdatum nicht mehr abgeschrieben (Restbuchwert als Abgang)." data-confirm-style="danger"<?php endif; ?>>
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="<?= e((string) $action) ?>">
            <div class="overflow-x-auto border-t border-slate-100 dark:border-slate-800">
                <table class="w-full text-sm">
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <?php foreach ($items as $item): ?>
                            <?php $stale = $item->isStale($cutoff); ?>
                            <tr>
                                <?php if ($action !== null): ?>
                                    <td class="w-8 px-4 py-2">
                                        <?php if (!$item->isResolved() && $item->inventoryNumberId !== null): ?>
                                            <input type="checkbox" name="item_ids[]" value="<?= e($item->id) ?>" <?= $category !== Category::Missing || $stale ? 'checked' : '' ?>
                                                   class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-slate-600" aria-label="<?= e($item->code) ?> auswählen">
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                                <td class="whitespace-nowrap px-4 py-2">
                                    <?php if ($item->inventoryNumberId !== null): ?>
                                        <a href="/inventurnummern/<?= e($item->inventoryNumberId) ?>" class="font-mono text-brand-700 hover:underline dark:text-brand-400"><?= e($item->code) ?></a>
                                    <?php else: ?>
                                        <span class="font-mono text-slate-700 dark:text-slate-300"><?= e($item->code) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-2 text-slate-700 dark:text-slate-300"><?= e($item->articleLabel ?? '') ?></td>
                                <td class="px-4 py-2 text-xs text-slate-500 dark:text-slate-400">
                                    <?php if ($category === Category::WrongLocation): ?>Soll-Lager: <?= e($item->expectedWarehouseName ?? '?') ?><?php endif; ?>
                                    <?php if ($item->absenceReason !== null): ?><?= e(InventoryUnitSnapshot::absenceLabel($item->absenceReason)) ?><?php endif; ?>
                                    <?php if ($category === Category::Missing): ?>
                                        zuletzt gesehen <?= $item->lastSeenAt !== null ? e($item->lastSeenAt->format('d.m.Y')) : 'nie' ?>
                                        <?php if ($stale): ?><span class="ml-1 font-medium text-red-700 dark:text-red-400">· seit über <?= $count->notSeenMonths ?> Monaten</span><?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap px-4 py-2 text-right text-xs text-slate-500 dark:text-slate-400">
                                    <?php if ($item->isResolved()): ?>
                                        <span class="font-medium text-emerald-700 dark:text-emerald-400"><?= e($resolutionLabels[$item->resolution] ?? (string) $item->resolution) ?></span>
                                        <span class="block"><?= e($item->resolvedAt?->format('d.m.Y') ?? '') ?><?= $item->resolvedByName !== null ? ' · ' . e($item->resolvedByName) : '' ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($action !== null && $openItems !== []): ?>
                <div class="flex flex-wrap items-end gap-3 border-t border-slate-100 px-4 py-3 dark:border-slate-800">
                    <?php if ($action === ResolveInventoryCountItems::ACTION_WRITE_OFF): ?>
                        <div>
                            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Abgangsdatum</label>
                            <input type="date" name="write_off_date" value="<?= e(($count->closedAt ?? new DateTimeImmutable())->format('Y-m-d')) ?>" class="mt-1 rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-900">
                        </div>
                        <div style="flex: 1 1 16rem">
                            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Grund</label>
                            <input type="text" name="write_off_reason" maxlength="500" value="<?= e('Inventur ' . $count->warehouseName . ' vom ' . $count->startedAt->format('d.m.Y') . ': nicht auffindbar') ?>" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-900">
                        </div>
                        <button type="submit" class="rounded-md bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700">Als verloren ausbuchen</button>
                    <?php elseif ($action === ResolveInventoryCountItems::ACTION_RELOCATE): ?>
                        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Ausgewählte <?= e($count->warehouseName) ?> zuordnen</button>
                    <?php else: ?>
                        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Ausmusterung stornieren</button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </form>
    </details>
<?php endforeach; ?>

<?php
// Audit history of the count (start, close, cancel), like on other detail pages.
$auditEntityType = \App\Domain\Audit\AuditEntityType::INVENTORY_COUNT;
$auditEntityId = $count->id;
require __DIR__ . '/../partials/audit_history.php';
