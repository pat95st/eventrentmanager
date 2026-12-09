<?php
/** @var array<string, string> $old */
/** @var array<string, string> $errors */
/** @var \App\Domain\Rental\Rental|null $rental */
/** @var \App\Domain\Rental\RentalIssuedItem|null $issuedItem */
/** @var \App\Domain\InventoryNumber\InventoryNumber|null $unit */
/** @var string|null $unitLabel */
/** @var \App\Domain\Rental\RentalIssuedItem[] $issuedItems */
/** @var \App\Application\Damage\DamageLabels $labels */

use App\Domain\Damage\DamageLiability;
use function App\Infrastructure\Http\e;

$val = static fn (string $key, string $default = ''): string => (string) ($old[$key] ?? $default);
$inputClass = static fn (string $field): string => 'mt-1 w-full rounded-md border px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 '
    . (isset($errors[$field]) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700');
$error = static fn (string $field): string => isset($errors[$field]) ? '<p class="mt-1 text-xs text-red-600 dark:text-red-400">' . e($errors[$field]) . '</p>' : '';
$back = $val('back') !== '' ? $val('back') : ($rental !== null ? '/veranstaltungen/' . $rental->id . '/schaeden' : '/schaeden');
$liabilityValue = $val('liability', $rental !== null ? DamageLiability::Kunde->value : DamageLiability::Intern->value);
?>

<div class="mb-6">
    <a href="<?= e($back) ?>" class="text-sm text-slate-500 hover:underline dark:text-slate-400">&larr; Zurück</a>
    <h1 class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100">Schaden melden</h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">
        <?php if ($rental !== null): ?>
            Veranstaltung <span class="font-medium text-slate-700 dark:text-slate-300"><?= e($rental->eventName) ?></span> · <?= e($labels->customer($rental->customerId) ?? '') ?>
        <?php else: ?>
            Interner Schaden ohne Veranstaltung (Lager, eigener Einsatz).
        <?php endif; ?>
    </p>
</div>

<form method="post" action="/schaeden" enctype="multipart/form-data" class="max-w-3xl space-y-5 rounded-lg border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
    <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">
    <input type="hidden" name="rental_id" value="<?= e($rental?->id ?? '') ?>">
    <input type="hidden" name="back" value="<?= e($val('back')) ?>">

    <?php if ($issuedItem !== null): ?>
        <input type="hidden" name="issued_item_id" value="<?= e($issuedItem->id) ?>">
        <div class="rounded-md bg-slate-50 px-3 py-2 text-sm text-slate-700 dark:bg-slate-800 dark:text-slate-300">
            Exemplar: <span class="font-mono"><?= e($unit?->number ?? '') ?></span> · <?= e($unitLabel ?? '') ?>
        </div>
    <?php elseif ($rental !== null): ?>
        <div>
            <label for="issued_item_id" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Betroffenes Exemplar <span class="font-normal text-slate-400">(optional)</span></label>
            <select id="issued_item_id" name="issued_item_id" class="<?= $inputClass('issued_item_id') ?>">
                <option value="">Kein bestimmtes Exemplar (z. B. Verschmutzung, fehlendes Zubehör)</option>
                <?php foreach ($issuedItems as $item): ?>
                    <option value="<?= e($item->id) ?>" <?= $val('issued_item_id') === $item->id ? 'selected' : '' ?>>
                        <?= e(($labels->unitNumber($item->inventoryNumberId) ?? '') . ' · ' . ($labels->article($item->articleId) ?? '')) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php else: ?>
        <div>
            <label for="inventory_number" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Inventarnummer</label>
            <input type="text" id="inventory_number" name="inventory_number" value="<?= e($val('inventory_number')) ?>" placeholder="z. B. MIK-0012 oder scannen" autofocus class="<?= $inputClass('inventory_number') ?> font-mono">
            <?= $error('inventory_number') ?>
            <?php if ($unit !== null): ?><p class="mt-1 text-xs text-slate-500"><?= e($unitLabel ?? '') ?></p><?php endif; ?>
        </div>
    <?php endif; ?>

    <div>
        <label for="title" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Was ist beschädigt?</label>
        <input type="text" id="title" name="title" maxlength="255" value="<?= e($val('title')) ?>" placeholder="z. B. Gehäuse eingedrückt, Kabel fehlt" class="<?= $inputClass('title') ?>">
        <?= $error('title') ?>
    </div>

    <div>
        <label for="description" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Beschreibung <span class="font-normal text-slate-400">(optional)</span></label>
        <textarea id="description" name="description" rows="3" class="<?= $inputClass('description') ?>"><?= e($val('description')) ?></textarea>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
            <label for="liability" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Haftung</label>
            <select id="liability" name="liability" class="<?= $inputClass('liability') ?>">
                <?php foreach (DamageLiability::cases() as $liability): ?>
                    <?php if ($rental === null && $liability !== DamageLiability::Intern) { continue; } ?>
                    <option value="<?= e($liability->value) ?>" <?= $liabilityValue === $liability->value ? 'selected' : '' ?>><?= e($liability->label()) ?> – <?= e($liability->description()) ?></option>
                <?php endforeach; ?>
            </select>
            <?= $error('liability') ?>
        </div>
        <div>
            <label for="estimated_amount" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Geschätzte Kosten in € <span class="font-normal text-slate-400">(optional)</span></label>
            <input type="text" inputmode="decimal" id="estimated_amount" name="estimated_amount" value="<?= e($val('estimated_amount')) ?>" placeholder="z. B. 80,00" class="<?= $inputClass('estimated_amount') ?>">
            <?= $error('estimated_amount') ?>
        </div>
    </div>

    <div class="space-y-2">
        <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
            <input type="checkbox" name="is_total_loss" value="1" class="mt-0.5" <?= $val('is_total_loss') === '1' ? 'checked' : '' ?>>
            <span>Verlust oder Totalschaden <span class="block text-xs text-slate-500 dark:text-slate-400">Ohne geschätzte Kosten wird der Wiederbeschaffungswert des Artikels vorgeschlagen, sonst der Einkaufspreis.</span></span>
        </label>
        <?php if ($rental === null || $issuedItem !== null || $issuedItems !== []): ?>
            <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
                <input type="hidden" name="blocks_unit" value="0">
                <input type="checkbox" name="blocks_unit" value="1" class="mt-0.5" <?= $val('blocks_unit', '1') === '1' ? 'checked' : '' ?>>
                <span>Exemplar für die Vermietung sperren <span class="block text-xs text-slate-500 dark:text-slate-400">Bis die Sperre am Schaden aufgehoben, ein daraus angelegter RMA-Vorgang abgeschlossen oder der Schaden erledigt ist.</span></span>
            </label>
        <?php endif; ?>
    </div>

    <div>
        <label for="files" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Fotos und Dateien <span class="font-normal text-slate-400">(optional, JPEG/PNG/WebP/HEIC/PDF, je max. 15 MB)</span></label>
        <input type="file" id="files" name="files[]" multiple accept="image/*,application/pdf" class="mt-1 block w-full text-sm text-slate-600 dark:text-slate-400">
    </div>

    <div class="flex items-center gap-3 border-t border-slate-100 pt-4 dark:border-slate-800">
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Schaden melden</button>
        <a href="<?= e($back) ?>" class="text-sm text-slate-500 hover:underline dark:text-slate-400">Abbrechen</a>
    </div>
</form>
