<?php
/** @var \App\Domain\Damage\DamageSettings $settings */
/** @var array<string, string> $errors */

use App\Domain\Damage\DamageSettings;
use function App\Infrastructure\Http\e;
?>

<div class="mb-6">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Kautionen &amp; Schäden</h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">Voreinstellungen für gemeldete Schäden und die steuerliche Behandlung von Schadensabrechnungen.</p>
</div>

<form method="post" action="/einstellungen/kautionen-schaeden" class="space-y-6 rounded-lg border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
    <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">

    <fieldset class="space-y-3">
        <legend class="text-sm font-semibold text-slate-700 dark:text-slate-300">Schadensabrechnung</legend>
        <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
            <input type="radio" name="invoice_taxable" value="0" class="mt-0.5" <?= !$settings->invoiceTaxable ? 'checked' : '' ?>>
            <span><span class="font-medium">Nicht steuerbar (ohne Umsatzsteuer)</span>
                <span class="block text-xs text-slate-500 dark:text-slate-400">Echter Schadenersatz ist in der Regel nicht umsatzsteuerbar. Die Schadensabrechnung zeigt dann den Hinweistext unten statt einer USt-Zeile.</span></span>
        </label>
        <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
            <input type="radio" name="invoice_taxable" value="1" class="mt-0.5" <?= $settings->invoiceTaxable ? 'checked' : '' ?>>
            <span><span class="font-medium">Mit Umsatzsteuer</span>
                <span class="block text-xs text-slate-500 dark:text-slate-400">Wie eine normale Rechnung mit dem Steuersatz aus „Steuern &amp; Firmendaten“.</span></span>
        </label>
        <p class="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
            Bitte im Zweifel mit Ihrer Steuerberatung abstimmen. Die Einstellung gilt für neu erstellte Schadensabrechnungen; bestehende behalten ihre Behandlung. Bei Kleinunternehmern fällt ohnehin keine Umsatzsteuer an.
        </p>
        <div>
            <label for="not_taxable_note" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Hinweistext bei Abrechnung ohne Umsatzsteuer</label>
            <input type="text" id="not_taxable_note" name="not_taxable_note" maxlength="500" value="<?= e((string) $settings->notTaxableNote) ?>" placeholder="<?= e(DamageSettings::DEFAULT_NOT_TAXABLE_NOTE) ?>"
                   class="mt-1 w-full rounded-md border <?= isset($errors['not_taxable_note']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
            <?php if (isset($errors['not_taxable_note'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['not_taxable_note']) ?></p><?php endif; ?>
            <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">Leer lassen für den Standardtext. Erscheint im PDF und als Befreiungsgrund in der XRechnung.</p>
        </div>
    </fieldset>

    <fieldset class="space-y-3 border-t border-slate-100 pt-4 dark:border-slate-800">
        <legend class="text-sm font-semibold text-slate-700 dark:text-slate-300">Schaden melden</legend>
        <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
            <input type="checkbox" name="block_unit_default" value="1" class="mt-0.5" <?= $settings->blockUnitDefault ? 'checked' : '' ?>>
            <span><span class="font-medium">Beschädigtes Exemplar standardmäßig sperren</span>
                <span class="block text-xs text-slate-500 dark:text-slate-400">Vorbelegung beim Melden, auch bei „Funktionstest nicht bestanden“ in der Rückgabe-Checkliste.</span></span>
        </label>
    </fieldset>

    <div class="border-t border-slate-100 pt-4 dark:border-slate-800">
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Speichern</button>
    </div>
</form>
