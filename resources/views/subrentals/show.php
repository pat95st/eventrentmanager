<?php
/** @var \App\Application\Subrental\Query\SubrentalDetail $detail */
/** @var string $defaultRecipient */

use App\Domain\Subrental\SubrentalStatus;
use App\Domain\User\Permission;
use App\Infrastructure\Http\Auth\CurrentUser;
use function App\Infrastructure\Http\e;

$entry = $detail->entry;
$subrental = $entry->subrental;
$status = $subrental->status;
$user = CurrentUser::get();
$canManage = $user?->has(Permission::Fremdanmietungen) ?? false;
$canSeeReceipts = $user?->has(Permission::Artikelverwaltung) ?? false;
$csrf = e(\App\Infrastructure\Http\Csrf::token());
$money = static fn (float $value): string => number_format($value, 2, ',', '.') . ' €';
$overdue = $subrental->isReturnOverdue(new DateTimeImmutable());
$awaitsReturn = $status->awaitsReturn();
$base = '/fremdanmietungen/' . e($subrental->id);
$button = 'rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800';
$primary = 'rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700';
$small = 'w-16 rounded-md border border-slate-300 px-2 py-1 text-xs dark:border-slate-700';
$itemsSubtotal = array_sum(array_map(static fn ($view) => $view->lineTotal, $entry->items));
?>

<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <a href="/fremdanmietungen" class="text-sm text-slate-500 hover:underline dark:text-slate-400">← Fremdanmietungen</a>
        <h1 class="mt-1 flex flex-wrap items-center gap-2 text-xl font-semibold text-slate-900 dark:text-slate-100">
            Fremdanmietung <?= e($subrental->subrentalNumber) ?>
            <span class="rounded-full px-2 py-0.5 text-xs font-medium <?= e($status->badgeClasses()) ?>"><?= e($status->label()) ?></span>
            <?php if ($overdue): ?><span class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700 dark:bg-red-950/40 dark:text-red-400">Rückgabe überfällig</span><?php endif; ?>
        </h1>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <?php if ($canManage && $subrental->isEditable()): ?>
            <a href="<?= $base ?>/bearbeiten" class="<?= $button ?>">Bearbeiten</a>
        <?php endif; ?>
        <a href="<?= $base ?>/pdf" target="_blank" class="<?= $button ?>">Bestell-PDF</a>
        <?php if ($canManage && $status === SubrentalStatus::Draft): ?>
            <form method="post" action="<?= $base ?>/bestellt"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><button class="<?= $primary ?>">Als bestellt markieren</button></form>
        <?php endif; ?>
        <?php if ($status === SubrentalStatus::Ordered): ?>
            <form method="post" action="<?= $base ?>/erhalten" data-confirm="Den Erhalt aller offenen Mengen buchen?" data-confirm-key="subrentals.receive_all"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><button class="<?= $button ?>">Alles erhalten</button></form>
        <?php endif; ?>
        <?php if ($awaitsReturn): ?>
            <form method="post" action="<?= $base ?>/zurueckgegeben" data-confirm="Die Rückgabe aller erhaltenen Mengen an den Lieferanten buchen?" data-confirm-key="subrentals.return_all"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><button class="<?= $button ?>">Alles zurückgegeben</button></form>
        <?php endif; ?>
        <?php if ($canManage && $status === SubrentalStatus::Returned): ?>
            <form method="post" action="<?= $base ?>/abgeschlossen"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><button class="<?= $primary ?>">Abschließen</button></form>
        <?php endif; ?>
        <?php if ($canManage && in_array($status, [SubrentalStatus::Draft, SubrentalStatus::Ordered], true)): ?>
            <form method="post" action="<?= $base ?>/storniert" data-confirm="Fremdanmietung stornieren?" data-confirm-key="subrentals.cancel"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><button class="<?= $button ?>">Stornieren</button></form>
        <?php endif; ?>
        <?php if ($canManage && $status === SubrentalStatus::Draft): ?>
            <form method="post" action="<?= $base ?>/loeschen" data-confirm="Fremdanmietung endgültig löschen?" data-confirm-key="subrentals.delete"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><button class="rounded-md border border-red-300 px-3 py-1.5 text-sm font-medium text-red-600 hover:bg-red-50 dark:border-red-700 dark:text-red-400 dark:hover:bg-red-950/40">Löschen</button></form>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <div class="grid grid-cols-1 gap-4 rounded-lg border border-slate-200 bg-white p-5 text-sm sm:grid-cols-2 dark:border-slate-800 dark:bg-slate-900">
            <div>
                <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Lieferant</p>
                <p class="mt-0.5 text-slate-900 dark:text-slate-100">
                    <?php if ($entry->supplier !== null): ?>
                        <?php if ($canSeeReceipts): ?><a href="/lieferanten/<?= e($entry->supplier->id) ?>/bearbeiten" class="text-brand-600 hover:underline dark:text-brand-400"><?= e($entry->supplier->name) ?></a><?php else: ?><?= e($entry->supplier->name) ?><?php endif; ?>
                        <?php if ($entry->supplier->customerNumber !== null && $entry->supplier->customerNumber !== ''): ?>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">Unsere Kundennummer: <?= e($entry->supplier->customerNumber) ?></span>
                        <?php endif; ?>
                    <?php else: ?>–<?php endif; ?>
                </p>
            </div>
            <div>
                <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Veranstaltung</p>
                <p class="mt-0.5 text-slate-900 dark:text-slate-100">
                    <?php if ($entry->rental !== null): ?>
                        <a href="/veranstaltungen/<?= e($entry->rental->id) ?>" class="text-brand-600 hover:underline dark:text-brand-400"><?= e($entry->rental->eventName) ?></a>
                        <span class="block text-xs text-slate-500 dark:text-slate-400"><?= e($entry->rental->startDate->format('d.m.Y')) ?> – <?= e($entry->rental->endDate->format('d.m.Y')) ?></span>
                    <?php else: ?>
                        <span class="text-slate-500 dark:text-slate-400">keine (nur Verfügbarkeit)</span>
                    <?php endif; ?>
                </p>
            </div>
            <div>
                <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Mietzeitraum</p>
                <p class="mt-0.5 text-slate-900 dark:text-slate-100"><?= e($subrental->rentFrom->format('d.m.Y')) ?> – <?= e($subrental->rentUntil->format('d.m.Y')) ?> (<?= $subrental->days() ?> <?= $subrental->days() === 1 ? 'Tag' : 'Tage' ?>)</p>
            </div>
            <div>
                <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Rückgabe an Lieferant bis</p>
                <p class="mt-0.5 <?= $overdue ? 'font-semibold text-red-600 dark:text-red-400' : 'text-slate-900 dark:text-slate-100' ?>"><?= e($subrental->returnDueAt->format('d.m.Y H:i')) ?> Uhr</p>
            </div>
            <?php if ($subrental->orderedAt !== null || $subrental->returnedAt !== null): ?>
                <div>
                    <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Bestellt am</p>
                    <p class="mt-0.5 text-slate-900 dark:text-slate-100"><?= $subrental->orderedAt !== null ? e($subrental->orderedAt->format('d.m.Y H:i')) : '–' ?></p>
                </div>
                <div>
                    <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Zurückgegeben am</p>
                    <p class="mt-0.5 text-slate-900 dark:text-slate-100"><?= $subrental->returnedAt !== null ? e($subrental->returnedAt->format('d.m.Y H:i')) : '–' ?></p>
                </div>
            <?php endif; ?>
            <?php if ($subrental->directBilling): ?>
                <div class="rounded-md bg-amber-50 p-3 text-amber-800 sm:col-span-2 dark:bg-amber-950/30 dark:text-amber-300">
                    <strong>Direktabrechnung:</strong> Der Lieferant stellt die Rechnung direkt an den Veranstalter. Die Kosten werden nicht über uns abgerechnet und in der Kalkulation nur informativ gezeigt.
                </div>
            <?php endif; ?>
            <?php if ($subrental->note !== null && $subrental->note !== ''): ?>
                <div class="sm:col-span-2">
                    <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Notiz</p>
                    <p class="mt-0.5 whitespace-pre-line text-slate-900 dark:text-slate-100"><?= e($subrental->note) ?></p>
                </div>
            <?php endif; ?>
        </div>

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <h2 class="border-b border-slate-100 px-5 py-3 text-sm font-semibold text-slate-700 dark:border-slate-800 dark:text-slate-300">Positionen</h2>
            <?php if ($entry->items === []): ?>
                <p class="p-5 text-sm text-slate-500 dark:text-slate-400">Noch keine Positionen erfasst.</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-medium uppercase tracking-wide text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                        <tr>
                            <th class="px-4 py-2">Position</th>
                            <th class="px-4 py-2 text-right">Menge</th>
                            <th class="px-4 py-2 text-right">Erhalten</th>
                            <th class="px-4 py-2 text-right">Beim Kunden</th>
                            <th class="px-4 py-2 text-right">Zurück</th>
                            <th class="px-4 py-2 text-right">Preis</th>
                            <th class="px-4 py-2 text-right">Summe</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <?php foreach ($entry->items as $view): ?>
                            <?php $item = $view->item; ?>
                            <tr class="align-top">
                                <td class="px-4 py-3">
                                    <span class="font-medium text-slate-900 dark:text-slate-100"><?= e($view->label) ?></span>
                                    <?php if (!$item->isArticle()): ?><span class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-500 dark:bg-slate-800 dark:text-slate-400">Freitext</span><?php endif; ?>
                                    <?php if ($item->supplierSerials !== null && $item->supplierSerials !== ''): ?>
                                        <span class="block text-xs text-slate-500 dark:text-slate-400">SN: <?= e($item->supplierSerials) ?></span>
                                    <?php endif; ?>
                                    <?php if ($item->isArticle() && $awaitsReturn): ?>
                                        <div class="mt-2 flex flex-wrap gap-3">
                                            <?php if ($item->openToReceive() > 0): ?>
                                                <form method="post" action="<?= $base ?>/positionen/erhalten" class="flex items-center gap-1">
                                                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                                    <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                                    <input type="number" name="quantity" min="1" max="<?= $item->openToReceive() ?>" value="<?= $item->openToReceive() ?>" class="<?= $small ?>">
                                                    <button class="rounded-md border border-slate-300 px-2 py-1 text-xs text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">erhalten</button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($item->openToReturn() > 0): ?>
                                                <form method="post" action="<?= $base ?>/positionen/zurueckgegeben" class="flex items-center gap-1"
                                                      <?= $view->outstandingAtCustomers > 0 ? 'data-confirm="' . e('Es sind noch ' . $view->outstandingAtCustomers . ' Stück beim Kunden. Trotzdem an den Lieferanten zurückgeben?') . '" data-confirm-key="subrentals.item.return_outstanding"' : '' ?>>
                                                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                                    <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                                    <input type="number" name="quantity" min="1" max="<?= $item->openToReturn() ?>" value="<?= $item->openToReturn() ?>" class="<?= $small ?>">
                                                    <button class="rounded-md border border-slate-300 px-2 py-1 text-xs text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">an Lieferant zurück</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right"><?= $item->quantity ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right"><?= $item->isArticle() ? $item->receivedQuantity : '–' ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right <?= $view->outstandingAtCustomers > 0 ? 'font-semibold text-amber-600 dark:text-amber-400' : '' ?>"><?= $item->isArticle() ? $view->outstandingAtCustomers : '–' ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right"><?= $item->isArticle() ? $item->returnedQuantity : '–' ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <?= e($money((float) $item->unitPrice)) ?>
                                    <span class="block text-xs text-slate-500 dark:text-slate-400"><?= e($item->pricingMode->label()) ?></span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-medium"><?= e($money($view->lineTotal)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="space-y-6">
        <?php if ($canManage): ?>
        <div class="rounded-lg border border-slate-200 bg-white p-5 text-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Kosten (netto)</h2>
            <dl class="space-y-1">
                <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">Positionen</dt><dd><?= e($money($itemsSubtotal)) ?></dd></div>
                <div class="flex justify-between">
                    <dt class="text-slate-500 dark:text-slate-400">Nebenkosten<?= $subrental->extraCostsNote !== null && $subrental->extraCostsNote !== '' ? ' (' . e($subrental->extraCostsNote) . ')' : '' ?></dt>
                    <dd><?= e($money((float) $subrental->extraCosts)) ?></dd>
                </div>
                <div class="flex justify-between border-t border-slate-100 pt-1 font-medium dark:border-slate-800"><dt>Geplant</dt><dd><?= e($money($entry->plannedCost)) ?></dd></div>
                <?php if ($entry->hasActualCost()): ?>
                    <div class="flex justify-between font-semibold text-slate-900 dark:text-slate-100"><dt>Tatsächlich (laut Beleg)</dt><dd><?= e($money((float) $subrental->actualCost)) ?></dd></div>
                <?php endif; ?>
            </dl>

            <?php if ($subrental->directBilling): ?>
                <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">Bei Direktabrechnung kann kein Beleg verknüpft werden.</p>
            <?php elseif ($status !== SubrentalStatus::Cancelled): ?>
                <form method="post" action="<?= $base ?>/beleg" class="mt-4 space-y-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Beleg des Lieferanten</label>
                    <select name="receipt_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
                        <option value="">– kein Beleg –</option>
                        <?php foreach ($detail->receiptOptions as $receipt): ?>
                            <option value="<?= e($receipt->id) ?>" <?= $subrental->receiptId === $receipt->id ? 'selected' : '' ?>>
                                <?= e($receipt->receiptDate->format('d.m.Y')) ?> · <?= e($receipt->receiptNumber ?? $receipt->originalFilename) ?> · <?= e($money((float) $receipt->amount)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Tatsächliche Kosten netto (leer = Betrag des Belegs)</label>
                    <input type="text" inputmode="decimal" name="actual_cost" value="<?= e($subrental->actualCost ?? '') ?>" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
                    <button class="<?= $button ?>">Speichern</button>
                    <?php if ($detail->receipt !== null && $canSeeReceipts): ?>
                        <a href="/belege/<?= e($detail->receipt->id) ?>" class="ml-2 text-xs text-brand-600 hover:underline dark:text-brand-400">Beleg öffnen</a>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-5 text-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Bestellung per E-Mail senden</h2>
            <form method="post" action="<?= $base ?>/senden" class="space-y-2">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="email" name="recipient_email" value="<?= e($defaultRecipient) ?>" required placeholder="E-Mail des Lieferanten" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
                <textarea name="note" rows="3" placeholder="Nachricht (optional)" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700"></textarea>
                <button class="<?= $button ?>">Senden</button>
                <p class="text-xs text-slate-500 dark:text-slate-400">Das Bestell-PDF wird angehängt.</p>
            </form>
        </div>
        <?php endif; ?>
    </div>
</div>
