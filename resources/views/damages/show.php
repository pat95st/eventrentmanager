<?php
/** @var \App\Application\Damage\Query\DamageDetail $detail */
/** @var array<string, string> $errors */
/** @var array<string, string> $old */
/** @var bool $canManage */
/** @var bool $canManageUnit */

use App\Domain\Damage\DamageLiability;
use App\Domain\Damage\DamageStatus;
use App\Domain\Rma\RmaKind;
use function App\Infrastructure\Http\e;

$damage = $detail->damage;
$csrf = \App\Infrastructure\Http\Csrf::token();
$money = static fn (?string $v): string => $v !== null ? number_format((float) $v, 2, ',', '.') . ' €' : '–';
$amountInput = static fn (?string $v): string => $v !== null ? number_format((float) $v, 2, ',', '') : '';
$val = static fn (string $key, string $current): string => array_key_exists($key, $old) ? (string) $old[$key] : $current;
$inputClass = static fn (string $field): string => 'mt-1 w-full rounded-md border px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 '
    . (isset($errors[$field]) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700');
$error = static fn (string $field): string => isset($errors[$field]) ? '<p class="mt-1 text-xs text-red-600 dark:text-red-400">' . e($errors[$field]) . '</p>' : '';
$locked = $damage->invoiceId !== null;
$btn = 'rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800';
$card = 'rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900';
// Missing accessories (migration 209)
$today = new DateTimeImmutable('today');
$isProvisional = $damage->status === DamageStatus::Vorlaeufig;
?>

<div class="mb-6">
    <a href="<?= e($damage->rentalId !== null ? '/veranstaltungen/' . $damage->rentalId . '/schaeden' : '/schaeden') ?>" class="text-sm text-slate-500 hover:underline dark:text-slate-400">&larr; <?= e($damage->rentalId !== null ? 'Schäden der Veranstaltung' : 'Alle Schäden') ?></a>
    <h1 class="mt-1 flex flex-wrap items-center gap-2 text-xl font-semibold text-slate-900 dark:text-slate-100">
        <?= e($damage->title) ?>
        <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium <?= $damage->status->badgeClasses() ?>"><?= e($damage->status->label()) ?></span>
        <?php if ($damage->isTotalLoss): ?><span class="inline-flex rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-medium text-red-700 ring-1 ring-inset ring-red-300 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-700">Verlust/Totalschaden</span><?php endif; ?>
    </h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">
        Gemeldet am <?= e($damage->reportedAt->format('d.m.Y H:i')) ?><?= $damage->reportedByName !== null ? ' von ' . e($damage->reportedByName) : '' ?>
    </p>
</div>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <div class="<?= $card ?>">
            <dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs text-slate-400 dark:text-slate-500">Veranstaltung</dt>
                    <dd class="text-slate-800 dark:text-slate-200">
                        <?php if ($detail->rental !== null): ?>
                            <a href="/veranstaltungen/<?= e($detail->rental->id) ?>" class="text-brand-700 hover:underline dark:text-brand-400"><?= e($detail->rental->eventName) ?></a>
                            <span class="block text-xs text-slate-500"><?= e($detail->rental->startDate->format('d.m.Y')) ?> – <?= e($detail->rental->endDate->format('d.m.Y')) ?></span>
                        <?php else: ?>
                            intern (ohne Veranstaltung)
                        <?php endif; ?>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-400 dark:text-slate-500">Kunde</dt>
                    <dd class="text-slate-800 dark:text-slate-200">
                        <?php if ($damage->customerId !== null): ?>
                            <a href="/kunden/<?= e($damage->customerId) ?>" class="hover:underline"><?= e($detail->customerName ?? '–') ?></a>
                        <?php else: ?>–<?php endif; ?>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-400 dark:text-slate-500">Material</dt>
                    <dd class="text-slate-800 dark:text-slate-200">
                        <?= e($detail->articleLabel ?? 'kein bestimmtes Exemplar') ?>
                        <?php if ($detail->inventoryNumber !== null): ?>
                            <a href="/inventurnummern/<?= e($detail->inventoryNumber->id) ?>" class="block font-mono text-xs text-brand-700 hover:underline dark:text-brand-400"><?= e($detail->inventoryNumber->number) ?></a>
                            <?php if ($detail->inventoryNumber->isRetired()): ?><span class="text-xs text-red-600 dark:text-red-400">ausgemustert am <?= e($detail->inventoryNumber->retiredAt?->format('d.m.Y') ?? '') ?></span><?php endif; ?>
                        <?php endif; ?>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-400 dark:text-slate-500">Haftung · Betrag</dt>
                    <dd class="text-slate-800 dark:text-slate-200">
                        <?= e($damage->liability->label()) ?> · <?= e($money($damage->billableAmount())) ?>
                        <?php if ($damage->finalAmount === null && $damage->estimatedAmount !== null): ?><span class="text-xs text-slate-500">(geschätzt)</span><?php endif; ?>
                    </dd>
                </div>
                <?php if ($damage->isAccessoryDamage()): ?>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-slate-400 dark:text-slate-500">Fehlendes Zubehör</dt>
                        <dd class="text-slate-800 dark:text-slate-200">
                            <?= e((string) $damage->accessoryQuantity) ?>× <?= e((string) $damage->accessoryDescription) ?>
                            · Ersatzwert <?= e($money($damage->accessoryUnitValue)) ?> je Stück
                            <?php if ($damage->accessoryReturnDeadline !== null && $damage->status->isOpen()): ?>
                                <span class="block text-xs <?= $damage->isReturnOverdue($today) ? 'font-medium text-red-600 dark:text-red-400' : 'text-slate-500 dark:text-slate-400' ?>">
                                    Nachlieferfrist: <?= e($damage->accessoryReturnDeadline->format('d.m.Y')) ?><?= $damage->isReturnOverdue($today) ? ' – abgelaufen' : '' ?>
                                </span>
                            <?php endif; ?>
                        </dd>
                    </div>
                <?php endif; ?>
                <?php if ($damage->description !== null): ?>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-slate-400 dark:text-slate-500">Beschreibung</dt>
                        <dd class="whitespace-pre-line text-slate-800 dark:text-slate-200"><?= e($damage->description) ?></dd>
                    </div>
                <?php endif; ?>
                <?php if ($damage->status === DamageStatus::Verworfen && $damage->discardReason !== null): ?>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-slate-400 dark:text-slate-500">Grund für das Verwerfen</dt>
                        <dd class="text-slate-800 dark:text-slate-200"><?= e($damage->discardReason) ?></dd>
                    </div>
                <?php endif; ?>
            </dl>
        </div>

        <?php if ($canManage): ?>
            <form method="post" action="/schaeden/<?= e($damage->id) ?>" class="<?= $card ?> space-y-4">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300">Bewertung</h2>
                <?php if ($locked): ?>
                    <p class="rounded-md bg-slate-50 px-3 py-2 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-400">Der Schaden ist abgerechnet. Haftung und Beträge sind deshalb nicht mehr änderbar.</p>
                <?php endif; ?>
                <div>
                    <label for="title" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Kurzbeschreibung</label>
                    <input type="text" id="title" name="title" maxlength="255" value="<?= e($val('title', $damage->title)) ?>" class="<?= $inputClass('title') ?>">
                    <?= $error('title') ?>
                </div>
                <div>
                    <label for="description" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Beschreibung</label>
                    <textarea id="description" name="description" rows="3" class="<?= $inputClass('description') ?>"><?= e($val('description', (string) $damage->description)) ?></textarea>
                </div>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label for="liability" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Haftung</label>
                        <select id="liability" name="liability" class="<?= $inputClass('liability') ?>" <?= $locked ? 'disabled' : '' ?>>
                            <?php foreach (DamageLiability::cases() as $liability): ?>
                                <?php if ($damage->isInternal() && $liability !== DamageLiability::Intern) { continue; } ?>
                                <option value="<?= e($liability->value) ?>" <?= $val('liability', $damage->liability->value) === $liability->value ? 'selected' : '' ?>><?= e($liability->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($locked): ?><input type="hidden" name="liability" value="<?= e($damage->liability->value) ?>"><?php endif; ?>
                        <?= $error('liability') ?>
                    </div>
                    <div>
                        <label for="estimated_amount" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Geschätzt in €</label>
                        <input type="text" inputmode="decimal" id="estimated_amount" name="estimated_amount" value="<?= e($val('estimated_amount', $amountInput($damage->estimatedAmount))) ?>" class="<?= $inputClass('estimated_amount') ?>" <?= $locked ? 'readonly' : '' ?>>
                        <?= $error('estimated_amount') ?>
                    </div>
                    <div>
                        <label for="final_amount" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Tatsächlich in €</label>
                        <input type="text" inputmode="decimal" id="final_amount" name="final_amount" value="<?= e($val('final_amount', $amountInput($damage->finalAmount))) ?>" class="<?= $inputClass('final_amount') ?>" <?= $locked ? 'readonly' : '' ?>>
                        <?= $error('final_amount') ?>
                    </div>
                </div>
                <?php if ($damage->isAccessoryDamage() && $damage->status->isOpen()): ?>
                    <div class="sm:w-1/3">
                        <label for="accessory_return_deadline" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Nachlieferfrist</label>
                        <input type="date" id="accessory_return_deadline" name="accessory_return_deadline" value="<?= e($val('accessory_return_deadline', $damage->accessoryReturnDeadline?->format('Y-m-d') ?? '')) ?>" class="<?= $inputClass('accessory_return_deadline') ?>">
                        <?= $error('accessory_return_deadline') ?>
                    </div>
                <?php endif; ?>
                <?php if ($detail->rma !== null && $detail->rma->workedHours !== null): ?>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Arbeitszeit laut RMA-Vorgang: <?= e(number_format((float) $detail->rma->workedHours, 2, ',', '.')) ?> h</p>
                <?php endif; ?>
                <div class="space-y-2">
                    <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
                        <?php if ($locked): ?><input type="hidden" name="is_total_loss" value="<?= $damage->isTotalLoss ? '1' : '0' ?>"><?php endif; ?>
                        <input type="checkbox" name="is_total_loss" value="1" class="mt-0.5" <?= $val('is_total_loss', $damage->isTotalLoss ? '1' : '0') === '1' ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?>>
                        <span>Verlust oder Totalschaden
                            <?php if ($detail->totalLossValue !== null): ?><span class="block text-xs text-slate-500 dark:text-slate-400">Wiederbeschaffungswert bzw. Einkaufspreis: <?= e($money($detail->totalLossValue)) ?></span><?php endif; ?>
                        </span>
                    </label>
                    <?php if ($damage->inventoryNumberId !== null): ?>
                        <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
                            <input type="hidden" name="blocks_unit" value="0">
                            <input type="checkbox" name="blocks_unit" value="1" class="mt-0.5" <?= $val('blocks_unit', $damage->blocksUnit ? '1' : '0') === '1' ? 'checked' : '' ?>>
                            <span>Exemplar für die Vermietung sperren</span>
                        </label>
                    <?php endif; ?>
                </div>
                <?= $error('status') ?>
                <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-4 dark:border-slate-800">
                    <button type="submit" class="<?= $btn ?>">Speichern</button>
                    <?php if ($damage->status === DamageStatus::Gemeldet): ?>
                        <button type="submit" name="assess" value="1" class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700">Speichern und als bewertet markieren</button>
                    <?php endif; ?>
                </div>
            </form>
        <?php endif; ?>

        <div class="<?= $card ?>">
            <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Fotos und Dateien</h2>
            <?php if ($detail->files === []): ?>
                <p class="mb-3 text-sm text-slate-500 dark:text-slate-400">Noch keine Dateien.</p>
            <?php else: ?>
                <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <?php foreach ($detail->files as $file): ?>
                        <?php $url = '/schaeden/' . $damage->id . '/dateien/' . $file->id; ?>
                        <div class="rounded-md border border-slate-200 p-2 text-xs dark:border-slate-700">
                            <a href="<?= e($url) ?>" target="_blank" rel="noopener">
                                <?php if ($file->isImage()): ?>
                                    <img src="<?= e($url) ?>" alt="<?= e($file->originalFilename) ?>" loading="lazy" class="mb-1 h-28 w-full rounded object-cover">
                                <?php else: ?>
                                    <span class="mb-1 flex h-28 items-center justify-center rounded bg-slate-100 text-slate-500 dark:bg-slate-800">PDF</span>
                                <?php endif; ?>
                            </a>
                            <div class="flex items-center justify-between gap-1">
                                <span class="truncate text-slate-600 dark:text-slate-400" title="<?= e($file->originalFilename) ?>"><?= e($file->originalFilename) ?></span>
                                <form method="post" action="<?= e($url) ?>/loeschen" data-confirm-key="damages.file.delete" data-confirm="Datei wirklich löschen?" data-confirm-style="danger">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                    <button type="submit" class="text-red-600 hover:underline dark:text-red-400" title="Löschen">✕</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <form method="post" action="/schaeden/<?= e($damage->id) ?>/dateien" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="file" name="files[]" multiple accept="image/*,application/pdf" class="text-sm text-slate-600 dark:text-slate-400">
                <button type="submit" class="<?= $btn ?>">Hochladen</button>
            </form>
        </div>
    </div>

    <div class="space-y-4">
        <?php if ($canManage && $damage->acceptsAccessoryReturn()): ?>
            <?php // Missing accessories (migration 209): late delivery and confirmation. ?>
            <div class="rounded-lg border border-orange-200 bg-orange-50 p-4 text-sm text-orange-800 dark:border-orange-900 dark:bg-orange-950/40 dark:text-orange-300 space-y-3">
                <h2 class="text-sm font-semibold">Nachlieferung</h2>
                <?php if ($isProvisional): ?>
                    <p class="text-xs">Vorläufig: Der Kunde kann das Zubehör noch nachliefern. Erst nach der Bestätigung kann der Schaden abgerechnet und mit der Kaution verrechnet werden.</p>
                <?php endif; ?>
                <form method="post" action="/schaeden/<?= e($damage->id) ?>/nachlieferung" class="flex flex-wrap items-end gap-2">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <label class="text-xs">Nachgeliefert
                        <input type="number" name="quantity" min="1" max="<?= e((string) $damage->accessoryQuantity) ?>" value="<?= e((string) $damage->accessoryQuantity) ?>" class="mt-1 block w-20 rounded-md border border-slate-300 px-2 py-1.5 text-sm text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                    </label>
                    <span class="pb-2 text-xs">von <?= e((string) $damage->accessoryQuantity) ?>× <?= e((string) $damage->accessoryDescription) ?></span>
                    <button type="submit" class="rounded-md bg-emerald-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-700">Zubehör nachgeliefert</button>
                </form>
                <p class="text-xs">Kommt alles zurück, wird der Schaden verworfen und eine Sperre des Exemplars aufgehoben.</p>
                <?php if ($isProvisional): ?>
                    <form method="post" action="/schaeden/<?= e($damage->id) ?>/status" class="border-t border-orange-200 pt-3 dark:border-orange-900">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <input type="hidden" name="status" value="<?= e($damage->confirmationTarget()->value) ?>">
                        <button type="submit" class="<?= $btn ?> bg-white dark:bg-slate-900">Bestätigen – wird nicht nachgeliefert</button>
                        <p class="mt-1 text-xs">Der Schaden wird danach „<?= e($damage->confirmationTarget()->label()) ?>“.</p>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($canManage): ?>
            <div class="<?= $card ?> space-y-3 text-sm">
                <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300">Status</h2>
                <?php
                $statusButtons = [];
                if ($damage->status === DamageStatus::Bewertet) {
                    $statusButtons[] = [DamageStatus::Gemeldet, 'Erneut bewerten'];
                    $statusButtons[] = [DamageStatus::Erledigt, 'Als erledigt markieren'];
                } elseif ($damage->status === DamageStatus::Abgerechnet) {
                    $statusButtons[] = [DamageStatus::Erledigt, 'Als erledigt markieren'];
                    if ($detail->invoice === null || $detail->invoice->status === \App\Domain\Invoice\InvoiceStatus::Cancelled) {
                        $statusButtons[] = [DamageStatus::Bewertet, 'Abrechnung lösen (storniert)'];
                    }
                } elseif ($damage->status === DamageStatus::Erledigt) {
                    $statusButtons[] = [$damage->invoiceId !== null ? DamageStatus::Abgerechnet : DamageStatus::Bewertet, 'Wieder öffnen'];
                } elseif ($damage->status === DamageStatus::Verworfen) {
                    $statusButtons[] = [DamageStatus::Gemeldet, 'Wiederherstellen'];
                }
                if ($damage->isAccessoryDamage() && $damage->invoiceId === null && in_array($damage->status, [DamageStatus::Gemeldet, DamageStatus::Bewertet], true)) {
                    $statusButtons[] = [DamageStatus::Vorlaeufig, 'Wieder vorläufig (Nachlieferung möglich)'];
                }
                ?>
                <div class="flex flex-wrap gap-2">
                    <?php foreach ($statusButtons as [$target, $label]): ?>
                        <form method="post" action="/schaeden/<?= e($damage->id) ?>/status">
                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                            <input type="hidden" name="status" value="<?= e($target->value) ?>">
                            <button type="submit" class="<?= $btn ?>"><?= e($label) ?></button>
                        </form>
                    <?php endforeach; ?>
                </div>
                <?php if (in_array($damage->status, [DamageStatus::Vorlaeufig, DamageStatus::Gemeldet, DamageStatus::Bewertet], true)): ?>
                    <form method="post" action="/schaeden/<?= e($damage->id) ?>/status" class="space-y-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <input type="hidden" name="status" value="verworfen">
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Verwerfen (kein Schaden, Kulanz ohne Folgen)</label>
                        <input type="text" name="reason" maxlength="500" placeholder="Grund" class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-sm dark:border-slate-700">
                        <button type="submit" class="<?= $btn ?>">Verwerfen</button>
                    </form>
                <?php endif; ?>
                <?php if ($damage->isBillable() && $damage->rentalId !== null): ?>
                    <a href="/veranstaltungen/<?= e($damage->rentalId) ?>/schaeden" class="block rounded-md bg-brand-600 px-3 py-2 text-center text-sm font-medium text-white hover:bg-brand-700">Schadensabrechnung erstellen</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($detail->invoice !== null): ?>
            <div class="<?= $card ?> text-sm">
                <h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">Schadensabrechnung</h2>
                <a href="/rechnungen/<?= e($detail->invoice->id) ?>" class="text-brand-700 hover:underline dark:text-brand-400"><?= e($detail->invoice->invoiceNumber ?? 'Entwurf') ?></a>
                <span class="text-slate-500">· <?= e($detail->invoice->status->label()) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($damage->inventoryNumberId !== null): ?>
            <div class="<?= $card ?> space-y-3 text-sm">
                <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300">Exemplar</h2>
                <?php if ($detail->isBlockingUnit()): ?>
                    <p class="rounded-md bg-red-50 px-3 py-2 text-red-800 dark:bg-red-950/40 dark:text-red-300">Für die Vermietung gesperrt.</p>
                    <?php if ($canManageUnit): ?>
                        <form method="post" action="/schaeden/<?= e($damage->id) ?>/sperre-aufheben">
                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                            <button type="submit" class="<?= $btn ?>">Sperre aufheben</button>
                        </form>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="text-slate-600 dark:text-slate-400">Nicht durch diesen Schaden gesperrt.</p>
                <?php endif; ?>

                <?php if ($detail->rma !== null): ?>
                    <p>RMA-Vorgang: <a href="/inventurnummern/<?= e($damage->inventoryNumberId) ?>/rma" class="text-brand-700 hover:underline dark:text-brand-400"><?= e($detail->rma->kind === RmaKind::Eigenreparatur ? 'Eigenreparatur' : 'Externe Reparatur') ?></a>
                        <span class="text-slate-500">· <?= e($detail->rma->status()->label()) ?></span></p>
                <?php elseif ($canManageUnit): ?>
                    <form method="post" action="/schaeden/<?= e($damage->id) ?>/rma" class="flex flex-wrap items-center gap-2">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <select name="kind" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
                            <option value="extern">Externe Reparatur</option>
                            <option value="eigenreparatur">Eigenreparatur</option>
                        </select>
                        <button type="submit" class="<?= $btn ?>">RMA anlegen</button>
                    </form>
                <?php endif; ?>

                <?php if ($canManageUnit && $detail->inventoryNumber !== null && !$detail->inventoryNumber->isRetired() && $damage->isTotalLoss): ?>
                    <form method="post" action="/inventurnummern/<?= e($detail->inventoryNumber->id) ?>/ausmustern" class="space-y-2 border-t border-slate-100 pt-3 dark:border-slate-800" data-confirm-key="inventory.retire" data-confirm-style="danger" data-confirm="Exemplar wirklich ausmustern? Es steht dann nicht mehr für die Vermietung zur Verfügung.">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <input type="hidden" name="back" value="/schaeden/<?= e($damage->id) ?>">
                        <input type="hidden" name="retired_reason" value="<?= e('Verlust/Totalschaden: ' . $damage->title) ?>">
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Ausmustern am</label>
                        <input type="date" name="retired_at" value="<?= e((new DateTimeImmutable('today'))->format('Y-m-d')) ?>" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
                        <select name="retirement_type" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700" aria-label="Abgangsart">
                        <?php foreach (\App\Domain\InventoryNumber\RetirementType::all() as $retirementTypeOption): ?>
                            <option value="<?= e($retirementTypeOption->value) ?>" <?= $retirementTypeOption === \App\Domain\InventoryNumber\RetirementType::Verschrottet ? 'selected' : '' ?>><?= e($retirementTypeOption->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                        <button type="submit" class="<?= $btn ?>">Exemplar ausmustern</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($canManage && $damage->invoiceId === null): ?>
            <form method="post" action="/schaeden/<?= e($damage->id) ?>/loeschen" data-confirm-key="damages.delete" data-confirm-style="danger" data-confirm="Schaden wirklich löschen? Fotos und Dateien werden ebenfalls gelöscht.">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <button type="submit" class="text-sm text-red-600 hover:underline dark:text-red-400">Schaden löschen</button>
            </form>
        <?php endif; ?>
    </div>
</div>
