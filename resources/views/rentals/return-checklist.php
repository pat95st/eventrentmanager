<?php
/** @var array<string, \App\Domain\Rack\FixedRack> $fixedRacks fest zugeordnete Racks je Geräte-Exemplar (Migration 115) */
$fixedRacks ??= [];
/** @var \App\Application\Rental\Query\RentalDetail $detail */

use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\t;

$rental = $detail->rental;
// Damages (migration 192)
$damagesEnabled = \App\Infrastructure\Http\DamageLookup::isAvailable();
$blockUnitDefault = \App\Infrastructure\Http\DamageLookup::blockUnitDefault();
// Missing accessories (migration 209)
$accessoryReturnDays = \App\Infrastructure\Http\DamageLookup::accessoryReturnDays();
$accessoryDamagesByIssuedItem = [];
foreach ($damagesEnabled ? \App\Infrastructure\Http\DamageLookup::forRental($rental->id) : [] as $rentalDamage) {
    if ($rentalDamage->isAccessoryDamage() && $rentalDamage->issuedItemId !== null && $rentalDamage->status !== \App\Domain\Damage\DamageStatus::Verworfen) {
        $accessoryDamagesByIssuedItem[$rentalDamage->issuedItemId][] = $rentalDamage;
    }
}
$hasAccessories = false;
foreach ($detail->items as $itemWithAccessories) {
    $hasAccessories = $hasAccessories || $itemWithAccessories->accessories !== [];
}

$pendingByArticle = [];
$returnedByArticle = [];
foreach ($detail->issuedItems as $issued) {
    if ($issued->issuedItem->returnedAt === null) {
        $pendingByArticle[$issued->article->id][] = $issued;
    } else {
        $returnedByArticle[$issued->article->id][] = $issued;
    }
}
?>

<div class="mb-6">
    <a href="/veranstaltungen/<?= e($rental->id) ?>" class="text-sm text-slate-500 hover:underline dark:text-slate-400"><?= e(t('rentals.return_checklist.back')) ?></a>
    <h1 class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100"><?= e(t('rentals.return_checklist.heading', ['event' => $rental->eventName])) ?></h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">
        <?= e($detail->customer->displayName()) ?> · <?= e($rental->startDate->format('d.m.Y')) ?> – <?= e($rental->endDate->format('d.m.Y')) ?>
    </p>
</div>

<?php
// Subrentals (migration 199): foreign pieces are taken back by quantity.
$foreignReturnRows = array_filter(
    \App\Infrastructure\Http\SubrentalLookup::foreignByArticle($rental),
    static fn (array $row) => $row['issued'] > 0
);
?>
<?php if ($foreignReturnRows !== []): ?>
    <div class="mb-6 rounded-lg border border-sky-200 bg-sky-50 p-4 dark:border-sky-900 dark:bg-sky-950/30">
        <h2 class="mb-1 text-sm font-semibold text-sky-800 dark:text-sky-300"><?= e(t('subrentals.return.heading')) ?></h2>
        <p class="mb-3 text-xs text-sky-700 dark:text-sky-400"><?= e(t('subrentals.return.hint')) ?></p>
        <div class="space-y-2">
            <?php foreach ($foreignReturnRows as $articleId => $row): ?>
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-md bg-white px-3 py-2 text-sm dark:bg-slate-900">
                    <div>
                        <p class="font-medium text-slate-800 dark:text-slate-200"><?= e($row['label']) ?> <span class="text-xs font-normal text-slate-500 dark:text-slate-400">(<?= e(t('subrentals.rental.foreign_short')) ?><?= $row['suppliers'] !== [] ? ', ' . e(implode(', ', $row['suppliers'])) : '' ?>)</span></p>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            <?= e(t('subrentals.return.counts', ['issued' => (string) $row['issued'], 'returned' => (string) ($row['issued'] - $row['outstanding'])])) ?>
                            <?php if ($row['outstanding'] > 0): ?>
                                · <span class="font-medium text-amber-700 dark:text-amber-400"><?= e(t('subrentals.return.missing', ['count' => (string) $row['outstanding']])) ?></span>
                            <?php endif; ?>
                        </p>
                    </div>
                    <?php if ($row['outstanding'] > 0): ?>
                        <form method="post" action="/veranstaltungen/<?= e($rental->id) ?>/fremdmaterial/rueckgabe" class="flex items-end gap-2">
                            <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">
                            <input type="hidden" name="article_id" value="<?= e((string) $articleId) ?>">
                            <input type="number" name="quantity" min="1" max="<?= $row['outstanding'] ?>" value="<?= $row['outstanding'] ?>" class="w-20 rounded-md border border-slate-300 px-2 py-1 text-sm dark:border-slate-700">
                            <button type="submit" class="rounded-md bg-sky-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-sky-700"><?= e(t('subrentals.return.submit')) ?></button>
                        </form>
                    <?php else: ?>
                        <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-emerald-300 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-700"><?= e(t('subrentals.return.complete')) ?></span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($detail->issuedItems === [] && $foreignReturnRows === []): ?>
    <div class="rounded-lg border border-slate-200 bg-white p-4 text-sm text-slate-500 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400">
        <?= t('rentals.return_checklist.no_issued', ['link' => '<a href="/veranstaltungen/' . e($rental->id) . '/ausgabe" class="underline">' . e(t('rentals.return_checklist.checklist_link')) . '</a>']) ?>
    </div>
<?php else: ?>
    <form method="post" action="/veranstaltungen/<?= e($rental->id) ?>/rueckgabe" class="mb-6 rounded-lg border border-brand-200 bg-brand-50 p-4 dark:border-brand-800 dark:bg-brand-950/40">
      <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">
        <label for="scan-input" class="block text-sm font-semibold text-brand-800 dark:text-brand-300"><?= e(t('rentals.return_checklist.scanner_label')) ?></label>
        <p class="mb-2 text-xs text-brand-700 dark:text-brand-400">
            <?= e(t('rentals.return_checklist.scanner_hint')) ?>
            <?php if ($damagesEnabled && $hasAccessories): ?>
                Gescannte Exemplare gelten mit vollständigem Zubehör als zurückgegeben – fehlt Zubehör, bitte die Zeile des Exemplars unten verwenden.
            <?php endif; ?>
        </p>
        <div class="mb-2 flex flex-wrap items-center gap-4 text-sm text-brand-800 dark:text-brand-300">
            <label class="flex items-center gap-1.5">
                <input type="radio" name="function_test_passed" value="1" checked>
                <?= e(t('rentals.return_checklist.test_passed')) ?>
            </label>
            <label class="flex items-center gap-1.5">
                <input type="radio" name="function_test_passed" value="0">
                <?= e(t('rentals.return_checklist.test_failed')) ?>
            </label>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <input
                type="text"
                id="scan-input"
                name="number"
                autofocus
                autocomplete="off"
                placeholder="z. B. BOS-AKS-0001"
                class="w-full rounded-md border border-brand-300 px-3 py-2 font-mono text-sm dark:border-brand-700 sm:max-w-xs"
            >
            <button type="submit" class="rounded-md bg-brand-600 px-3 py-2 text-sm font-medium text-white hover:bg-brand-700">
                <?= e(t('rentals.return_checklist.capture')) ?>
            </button>
            <button type="button" id="camera-scan-button" class="inline-flex items-center gap-1.5 rounded-md border border-brand-300 bg-white px-3 py-2 text-sm font-medium text-brand-700 hover:bg-brand-50 dark:border-brand-700 dark:bg-slate-900 dark:text-brand-300 dark:hover:bg-slate-800">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="M4 5a2 2 0 00-2 2v7a2 2 0 002 2h12a2 2 0 002-2V7a2 2 0 00-2-2h-1.586a1 1 0 01-.707-.293l-.828-.828A2 2 0 0012.172 3H7.828a2 2 0 00-1.414.586l-.828.828A1 1 0 014.879 5H4z"/>
                    <path fill-rule="evenodd" d="M10 8a3 3 0 100 6 3 3 0 000-6zm-4.5 3a4.5 4.5 0 119 0 4.5 4.5 0 01-9 0z" clip-rule="evenodd"/>
                </svg>
                <?= e(t('rentals.return_checklist.scan_with_camera')) ?>
            </button>
        </div>
    </form>

    <dialog id="camera-scan-dialog" class="modal-panel w-full max-w-md rounded-lg border border-slate-200 p-0 backdrop:bg-black/40 dark:border-slate-700 dark:bg-slate-900">
        <div class="p-4">
            <h3 class="mb-3 text-sm font-semibold text-slate-800 dark:text-slate-200"><?= e(t('rentals.return_checklist.camera_scan_title')) ?></h3>
            <div class="relative overflow-hidden rounded-md bg-black">
                <video id="camera-scan-video" class="w-full" autoplay playsinline muted></video>
                <div id="camera-scan-flash" class="pointer-events-none absolute inset-0 hidden border-4 border-emerald-400"></div>
            </div>
            <p id="camera-scan-error" class="mt-3 hidden rounded-md bg-red-50 px-3 py-2 text-xs text-red-800 ring-1 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-800"></p>
            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400"><?= e(t('rentals.return_checklist.camera_scan_hint')) ?></p>
            <div class="mt-4 flex justify-end">
                <button type="button" id="camera-scan-cancel" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                    <?= e(t('common.cancel')) ?>
                </button>
            </div>
        </div>
    </dialog>

    <script src="/assets/js/barcode-scanner.js" defer></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.BarcodeScanner) {
                window.BarcodeScanner.attach({
                    buttonId: 'camera-scan-button',
                    dialogId: 'camera-scan-dialog',
                    videoId: 'camera-scan-video',
                    flashId: 'camera-scan-flash',
                    errorId: 'camera-scan-error',
                    cancelId: 'camera-scan-cancel',
                    inputId: 'scan-input',
                    messages: {
                        permission: <?= json_encode(t('rentals.return_checklist.camera_error_permission'), JSON_THROW_ON_ERROR) ?>,
                        noCamera: <?= json_encode(t('rentals.return_checklist.camera_error_no_camera'), JSON_THROW_ON_ERROR) ?>,
                        insecure: <?= json_encode(t('rentals.return_checklist.camera_error_insecure'), JSON_THROW_ON_ERROR) ?>,
                        generic: <?= json_encode(t('rentals.return_checklist.camera_error_generic'), JSON_THROW_ON_ERROR) ?>
                    }
                });
            }
        });
    </script>

    <div class="space-y-4">
        <?php foreach ($detail->items as $entry): ?>
            <?php
            $pending = $pendingByArticle[$entry->article->id] ?? [];
            $returned = $returnedByArticle[$entry->article->id] ?? [];
            if ($pending === [] && $returned === []) {
                continue;
            }
            $complete = $pending === [];
            ?>
            <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300"><?= e($entry->displayName()) ?></h2>
                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium <?= $complete ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-300 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-700' : 'bg-amber-50 text-amber-800 ring-1 ring-amber-300 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-700' ?>">
                        <?= e(t('rentals.return_checklist.returned_of', ['returned' => (string) count($returned), 'total' => (string) (count($returned) + count($pending))])) ?>
                    </span>
                </div>

                <?php if ($returned !== []): ?>
                    <div class="mb-3 divide-y divide-slate-100 dark:divide-slate-800">
                        <?php foreach ($returned as $entryReturned): ?>
                            <div class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                                <span class="font-mono text-slate-700 dark:text-slate-300">
                                    ✓ <?= e($entryReturned->inventoryNumber->number) ?>
                                    <?php if (isset($fixedRacks[$entryReturned->inventoryNumber->id])): ?>
                                    <span class="ml-1 inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 font-sans text-xs font-medium text-amber-800 ring-1 ring-amber-300 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-700" title="Fest zugeordnetes Rack – geht mit diesem Gerät mit">+ Rack <?= e($fixedRacks[$entryReturned->inventoryNumber->id]->name) ?> (<?= e($fixedRacks[$entryReturned->inventoryNumber->id]->rackNumber) ?>)</span>
                                <?php endif; ?>
                                    <?php if ($entryReturned->issuedItem->functionTestPassed === false): ?>
                                        <span class="ml-1 inline-flex items-center rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-800 ring-1 ring-red-300 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-700">
                                            <?= e(t('rentals.return_checklist.test_failed_badge')) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="ml-1 inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-800 ring-1 ring-emerald-300 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-700">
                                            <?= e(t('rentals.return_checklist.test_ok_badge')) ?>
                                        </span>
                                    <?php endif; ?>
                                </span>
                                <?php foreach ($accessoryDamagesByIssuedItem[$entryReturned->issuedItem->id] ?? [] as $accessoryDamage): ?>
                                    <?php // Missing accessories (migration 209): link to the damage, where a late delivery is recorded. ?>
                                    <a href="/schaeden/<?= e($accessoryDamage->id) ?>" class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium <?= e($accessoryDamage->status->badgeClasses()) ?>" title="Schaden öffnen – dort kann eine Nachlieferung erfasst werden">
                                        <?= e((string) $accessoryDamage->title) ?> · <?= e($accessoryDamage->status->label()) ?>
                                        <?php if ($accessoryDamage->isReturnOverdue(new DateTimeImmutable('today'))): ?>
                                            · Frist abgelaufen
                                        <?php elseif ($accessoryDamage->status === \App\Domain\Damage\DamageStatus::Vorlaeufig && $accessoryDamage->accessoryReturnDeadline !== null): ?>
                                            · bis <?= e($accessoryDamage->accessoryReturnDeadline->format('d.m.Y')) ?>
                                        <?php endif; ?>
                                    </a>
                                <?php endforeach; ?>
                                <?php if ($damagesEnabled): ?>
                                    <a href="/schaeden/neu?ausgabe=<?= e($entryReturned->issuedItem->id) ?>" class="text-xs font-medium text-slate-600 hover:underline dark:text-slate-400">Schaden melden</a>
                                <?php endif; ?>
                                <form method="post" action="/ausgaben/<?= e($entryReturned->issuedItem->id) ?>/rueckgabe-rueckgaengig" data-confirm-key="rentals.return.undo" data-confirm="<?= e(t('rentals.return_checklist.confirm_undo_return')) ?>" data-confirm-style="danger">
                                  <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">
                                    <input type="hidden" name="rental_id" value="<?= e($rental->id) ?>">
                                    <button type="submit" class="text-xs font-medium text-red-600 hover:underline dark:text-red-400"><?= e(t('rentals.return_checklist.undo_short')) ?></button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($pending !== []): ?>
                    <div class="divide-y divide-slate-100 border-t border-slate-100 dark:divide-slate-800 dark:border-slate-800">
                        <?php foreach ($pending as $entryPending): ?>
                            <form method="post" action="/veranstaltungen/<?= e($rental->id) ?>/rueckgabe" enctype="multipart/form-data" class="return-item-form flex flex-wrap items-center justify-between gap-3 py-2">
                              <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">
                                <input type="hidden" name="issued_item_id" value="<?= e($entryPending->issuedItem->id) ?>">
                                <span class="font-mono text-sm text-slate-700 dark:text-slate-300"><?= e($entryPending->inventoryNumber->number) ?>
                                <?php if (isset($fixedRacks[$entryPending->inventoryNumber->id])): ?>
                                    <span class="ml-1 inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 font-sans text-xs font-medium text-amber-800 ring-1 ring-amber-300 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-700" title="Fest zugeordnetes Rack – geht mit diesem Gerät mit">+ Rack <?= e($fixedRacks[$entryPending->inventoryNumber->id]->name) ?> (<?= e($fixedRacks[$entryPending->inventoryNumber->id]->rackNumber) ?>)</span>
                                <?php endif; ?></span>
                                <div class="flex flex-wrap items-center gap-3">
                                    <label class="flex items-center gap-1 text-xs text-slate-600 dark:text-slate-400">
                                        <input type="radio" name="function_test_passed" value="1" checked>
                                        <?= e(t('rentals.return_checklist.test_ok_short')) ?>
                                    </label>
                                    <label class="flex items-center gap-1 text-xs text-slate-600 dark:text-slate-400">
                                        <input type="radio" name="function_test_passed" value="0">
                                        <?= e(t('rentals.return_checklist.test_failed_short')) ?>
                                    </label>
                                    <button type="submit" class="rounded-md bg-brand-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-brand-700">
                                        <?= e(t('rentals.return_checklist.record_return')) ?>
                                    </button>
                                </div>
                                <?php $returnCounters = \App\Infrastructure\Http\RoutineMaintenanceLookup::countersForUnit($entryPending->inventoryNumber); ?>
                                <?php if ($returnCounters !== []): ?>
                                    <?php // Routine maintenance (migration 208): hour counter readings at return. ?>
                                    <?php $lastReadings = \App\Infrastructure\Http\RoutineMaintenanceLookup::latestReadings($entryPending->inventoryNumber); ?>
                                    <div class="flex w-full flex-wrap items-center gap-3 rounded-md bg-slate-50 px-3 py-2 text-xs text-slate-600 dark:bg-slate-800/50 dark:text-slate-400">
                                        <?php foreach ($returnCounters as $returnCounter): ?>
                                            <?php $lastReading = $lastReadings[$returnCounter->id] ?? null; ?>
                                            <label class="flex items-center gap-1.5">
                                                <?= e($returnCounter->name) ?><?= $returnCounter->requiredOnReturn ? ' *' : '' ?>
                                                <input name="counter[<?= e($returnCounter->id) ?>]" inputmode="decimal" <?= $returnCounter->requiredOnReturn ? 'required' : '' ?>
                                                       placeholder="<?= $lastReading !== null ? e(\App\Domain\RoutineMaintenance\Thresholds::formatHours($lastReading->value)) : 'Stunden' ?>"
                                                       title="<?= $lastReading !== null ? e('Zuletzt ' . \App\Domain\RoutineMaintenance\Thresholds::formatHours($lastReading->value) . ' h am ' . $lastReading->recordedAt->format('d.m.Y')) : 'Noch kein Zählerstand erfasst' ?>"
                                                       class="w-24 rounded-md border border-slate-300 px-2 py-1 text-sm dark:border-slate-700 dark:bg-slate-900"> h
                                            </label>
                                            <label class="flex items-center gap-1" title="Der Zähler wurde zurückgesetzt oder getauscht, ein kleinerer Wert ist richtig.">
                                                <input type="checkbox" name="counter_reset[<?= e($returnCounter->id) ?>]" value="1"> zurückgesetzt
                                            </label>
                                        <?php endforeach; ?>
                                        <label class="flex items-center gap-1" title="Mehr Stunden als seit der Ausgabe vergangen sind trotzdem übernehmen.">
                                            <input type="checkbox" name="confirm_implausible" value="1"> Wert bestätigen
                                        </label>
                                    </div>
                                <?php endif; ?>
                                <?php if ($damagesEnabled && $entry->accessories !== []): ?>
                                    <?php // Missing accessories (migration 209): returned pieces per accessory line, missing ones become damages. ?>
                                    <div class="accessory-fields w-full rounded-md bg-slate-50 px-3 py-2 text-xs text-slate-600 dark:bg-slate-800/50 dark:text-slate-400">
                                        <p class="mb-1.5 font-medium text-slate-700 dark:text-slate-300">Zubehör zurück</p>
                                        <div class="flex flex-wrap gap-x-5 gap-y-2">
                                            <?php foreach ($entry->accessories as $accessory): ?>
                                                <div class="accessory-line flex flex-wrap items-center gap-1.5">
                                                    <input type="hidden" name="accessory_expected[<?= e($accessory->id) ?>]" value="<?= $accessory->quantity ?>">
                                                    <input type="number" name="accessory_returned[<?= e($accessory->id) ?>]" min="0" max="<?= $accessory->quantity ?>" value="<?= $accessory->quantity ?>" data-expected="<?= $accessory->quantity ?>"
                                                           aria-label="<?= e('Zurückgegeben: ' . $accessory->description) ?>"
                                                           class="accessory-returned w-14 rounded-md border border-slate-300 px-1.5 py-1 text-sm dark:border-slate-700 dark:bg-slate-900">
                                                    <span>von <?= $accessory->quantity ?>× <?= e($accessory->description) ?></span>
                                                    <label class="accessory-value hidden items-center gap-1 text-orange-800 dark:text-orange-300" title="Ersatzwert je fehlendem Stück, vorgeschlagen aus dem Artikel">
                                                        à
                                                        <input type="text" inputmode="decimal" name="accessory_value[<?= e($accessory->id) ?>]" placeholder="Ersatzwert"
                                                               value="<?= $accessory->replacementValue !== null ? e(number_format((float) $accessory->replacementValue, 2, ',', '')) : '' ?>"
                                                               class="w-20 rounded-md border border-slate-300 px-1.5 py-1 text-sm dark:border-slate-700 dark:bg-slate-900"> €
                                                    </label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="accessory-missing mt-2 hidden space-y-1.5 rounded-md border border-orange-200 bg-orange-50 p-2 text-orange-800 dark:border-orange-900 dark:bg-orange-950/40 dark:text-orange-300">
                                            <p class="font-medium">Für fehlende Stücke wird je Zubehör ein Schaden mit dem Ersatzwert angelegt.</p>
                                            <div class="flex flex-wrap items-center gap-4">
                                                <label class="flex items-center gap-1" title="Der Kunde kann das Zubehör noch nachliefern. Der Schaden wird erst nach Bestätigung abrechenbar.">
                                                    <input type="hidden" name="accessory_provisional" value="0">
                                                    <input type="checkbox" name="accessory_provisional" value="1" checked> vorläufig – Nachlieferung möglich (Frist <?= $accessoryReturnDays ?> Tage)
                                                </label>
                                                <label class="flex items-center gap-1">
                                                    <input type="hidden" name="accessory_block_unit" value="0">
                                                    <input type="checkbox" name="accessory_block_unit" value="1"> Exemplar sperren
                                                </label>
                                                <label class="flex items-center gap-1">RMA:
                                                    <select name="accessory_rma_kind" class="rounded-md border border-slate-300 px-1.5 py-1 text-xs text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                                                        <option value="">keins</option>
                                                        <option value="eigenreparatur">Eigenreparatur (Zubehör nachbeschaffen)</option>
                                                        <option value="extern">Extern</option>
                                                    </select>
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <?php if ($damagesEnabled): ?>
                                    <?php // Damages (migration 192): details of the damage reported for a failed function test. ?>
                                    <div class="damage-fields hidden w-full space-y-2 rounded-md border border-red-200 bg-red-50/50 p-3 text-xs dark:border-red-900 dark:bg-red-950/20">
                                        <p class="font-medium text-red-800 dark:text-red-300">Es wird ein Schaden gemeldet.</p>
                                        <textarea name="damage_description" rows="2" placeholder="Was ist defekt? (optional)" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700"></textarea>
                                        <input type="file" name="files[]" multiple accept="image/*,application/pdf" class="block w-full text-xs text-slate-600 dark:text-slate-400">
                                        <div class="flex flex-wrap items-center gap-4 text-slate-700 dark:text-slate-300">
                                            <label class="flex items-center gap-1">
                                                <input type="hidden" name="block_unit" value="0">
                                                <input type="checkbox" name="block_unit" value="1" <?= $blockUnitDefault ? 'checked' : '' ?>> Exemplar sperren
                                            </label>
                                            <label class="flex items-center gap-1">RMA:
                                                <select name="rma_kind" class="rounded-md border border-slate-300 px-1.5 py-1 text-xs dark:border-slate-700">
                                                    <option value="">keins</option>
                                                    <option value="extern">Externe Reparatur</option>
                                                    <option value="eigenreparatur">Eigenreparatur</option>
                                                </select>
                                            </label>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </form>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<script>
    // Missing accessories (migration 209): show value and damage options while pieces are missing.
    document.querySelectorAll('.accessory-fields').forEach(function (box) {
        var missingBox = box.querySelector('.accessory-missing');
        var update = function () {
            var anyMissing = false;
            box.querySelectorAll('.accessory-line').forEach(function (line) {
                var input = line.querySelector('.accessory-returned');
                var missing = input.value !== '' && parseInt(input.value, 10) < parseInt(input.dataset.expected, 10);
                anyMissing = anyMissing || missing;
                var value = line.querySelector('.accessory-value');
                value.classList.toggle('hidden', !missing);
                value.classList.toggle('flex', missing);
            });
            missingBox.classList.toggle('hidden', !anyMissing);
        };
        box.querySelectorAll('.accessory-returned').forEach(function (input) {
            input.addEventListener('input', update);
        });
        update();
    });

    // Damages (migration 192): show the damage fields of a unit while "test failed" is selected.
    document.querySelectorAll('.return-item-form').forEach(function (form) {
        var fields = form.querySelector('.damage-fields');
        if (!fields) {
            return;
        }
        form.querySelectorAll('input[name="function_test_passed"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                fields.classList.toggle('hidden', !(radio.value === '0' && radio.checked));
            });
        });
    });
</script>
