<?php
/**
 * Form fields of an inspection type (new or edit).
 *
 * @var \App\Domain\Inspection\InspectionType|null $formType
 * @var \App\Domain\Inspection\InspectionRegulation[] $regulations
 * @var \App\Domain\Inspection\InspectionRight[] $rights
 */

use App\Domain\Inspection\ExpiredPolicy;
use App\Domain\Rma\RmaKind;
use function App\Infrastructure\Http\e;

$input = 'mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-900';
$label = 'block text-xs font-medium text-slate-600 dark:text-slate-400';
$check = 'flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300';
$t = $formType;
?>
<div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
    <div>
        <label class="<?= $label ?>">Name *</label>
        <input name="name" required maxlength="150" value="<?= e($t?->name ?? '') ?>" placeholder="z. B. UVV-Prüfung Kettenzug" class="<?= $input ?>">
    </div>
    <div>
        <label class="<?= $label ?>">Beschreibung</label>
        <input name="description" maxlength="2000" value="<?= e($t?->description ?? '') ?>" placeholder="optional" class="<?= $input ?>">
    </div>
    <div>
        <label class="<?= $label ?>">Standard-Prüfintervall (Monate)</label>
        <input name="interval_months" type="number" min="1" max="240" value="<?= e($t?->intervalMonths !== null ? (string) $t->intervalMonths : ($t === null ? '12' : '')) ?>" placeholder="leer = ohne festes Intervall" class="<?= $input ?>">
        <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">Am Artikel überschreibbar. Ohne Intervall gibt es keine Fälligkeit und keine Sperre bei Ablauf.</p>
    </div>
    <div>
        <label class="<?= $label ?>">„Bald fällig“ ab (Tage vorher)</label>
        <input name="due_soon_days" type="number" min="0" max="365" value="<?= e((string) ($t?->dueSoonDays ?? 28)) ?>" class="<?= $input ?>">
    </div>
</div>

<div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
    <fieldset>
        <legend class="<?= $label ?>">Regelungen</legend>
        <?php if ($regulations === []): ?>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Noch keine Regelungen angelegt.</p>
        <?php endif; ?>
        <div class="mt-1 space-y-1">
            <?php foreach ($regulations as $regulation): ?>
                <?php $checked = $t !== null && in_array($regulation->id, $t->regulationIds, true); ?>
                <?php if (!$regulation->isActive && !$checked) { continue; } ?>
                <label class="<?= $check ?>"><input type="checkbox" name="regulation_ids[]" value="<?= e($regulation->id) ?>" <?= $checked ? 'checked' : '' ?>> <?= e($regulation->code) ?></label>
            <?php endforeach; ?>
        </div>
    </fieldset>
    <fieldset>
        <legend class="<?= $label ?>">Nötige Prüfrechte (eines davon genügt)</legend>
        <?php if ($rights === []): ?>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Noch keine Prüfrechte angelegt.</p>
        <?php endif; ?>
        <div class="mt-1 space-y-1">
            <?php foreach ($rights as $right): ?>
                <?php $checked = $t !== null && in_array($right->id, $t->rightIds, true); ?>
                <?php if (!$right->isActive && !$checked) { continue; } ?>
                <label class="<?= $check ?>"><input type="checkbox" name="right_ids[]" value="<?= e($right->id) ?>" <?= $checked ? 'checked' : '' ?>> <?= e($right->name) ?></label>
            <?php endforeach; ?>
        </div>
        <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">Ohne Prüfrecht dürfen alle mit dem Recht „Prüfungen“ oder „Artikelverwaltung“ erfassen.</p>
    </fieldset>
</div>

<fieldset class="mt-4 rounded-md border border-slate-200 p-3 dark:border-slate-700">
    <legend class="px-1 text-xs font-semibold text-slate-700 dark:text-slate-300">Bei nicht bestandener Prüfung</legend>
    <div class="space-y-2">
        <label class="<?= $check ?>"><input type="checkbox" name="on_fail_block" value="1" <?= ($t?->onFailBlock ?? true) ? 'checked' : '' ?>> Gerät für die Ausgabe sperren, bis eine bestandene Prüfung vorliegt</label>
        <div class="flex flex-wrap items-center gap-2">
            <label class="<?= $check ?>"><input type="checkbox" name="on_fail_create_rma" value="1" <?= ($t?->onFailCreateRma ?? false) ? 'checked' : '' ?>> RMA-Vorgang anlegen:</label>
            <select name="on_fail_rma_kind" class="rounded-md border border-slate-300 px-2 py-1 text-sm dark:border-slate-700 dark:bg-slate-900">
                <?php foreach (RmaKind::cases() as $kind): ?>
                    <option value="<?= e($kind->value) ?>" <?= ($t?->onFailRmaKind ?? RmaKind::Extern) === $kind ? 'selected' : '' ?>><?= e($kind->label()) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <label class="<?= $check ?>"><input type="checkbox" name="on_fail_notify" value="1" <?= ($t?->onFailNotify ?? false) ? 'checked' : '' ?>> Benachrichtigen (E-Mail, bei aktivierten Push-Benachrichtigungen auch Push):</label>
        <div class="ml-6 space-y-1">
            <label class="<?= $check ?>"><input type="checkbox" name="notify_rights_holders" value="1" <?= ($t?->notifyRightsHolders ?? false) ? 'checked' : '' ?>> Benutzer mit einem Prüfrecht dieses Typs</label>
            <label class="<?= $check ?>"><input type="checkbox" name="notify_admins" value="1" <?= ($t?->notifyAdmins ?? true) ? 'checked' : '' ?>> Administratoren</label>
            <label class="<?= $label ?>">Weitere E-Mail-Adressen (durch Komma oder Zeilenumbruch getrennt)
                <textarea name="notify_emails" rows="2" class="<?= $input ?>"><?= e(implode("\n", $t?->notifyEmails ?? [])) ?></textarea>
            </label>
        </div>
    </div>
</fieldset>

<div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
    <div class="sm:col-span-2">
        <label class="<?= $label ?>">Abgelaufene oder fehlende Prüfung bei der Ausgabe</label>
        <select name="on_expired" class="<?= $input ?>">
            <?php foreach (ExpiredPolicy::all() as $policy): ?>
                <option value="<?= e($policy->value) ?>" <?= ($t?->onExpired ?? ExpiredPolicy::Warn) === $policy ? 'selected' : '' ?>><?= e($policy->label()) ?></option>
            <?php endforeach; ?>
        </select>
        <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">Geprüft wird gegen das Rückgabedatum: Läuft die Prüfung während der Vermietung ab, gilt sie ebenfalls als abgelaufen.</p>
    </div>
    <div>
        <label class="<?= $label ?>">Reihenfolge</label>
        <input name="sort_order" type="number" value="<?= e((string) ($t?->sortOrder ?? '')) ?>" class="<?= $input ?>">
    </div>
</div>
<?php if ($t !== null): ?>
    <label class="mt-3 <?= $check ?>"><input type="checkbox" name="is_active" value="1" <?= $t->isActive ? 'checked' : '' ?>> Aktiv</label>
<?php endif; ?>
