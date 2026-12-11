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
        <div>
            <label for="accessory_return_days" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Nachlieferfrist für fehlendes Zubehör (Tage)</label>
            <input type="number" id="accessory_return_days" name="accessory_return_days" min="0" max="365" value="<?= e((string) $settings->accessoryReturnDays) ?>"
                   class="mt-1 w-28 rounded-md border <?= isset($errors['accessory_return_days']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
            <?php if (isset($errors['accessory_return_days'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['accessory_return_days']) ?></p><?php endif; ?>
            <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">Fehlt bei der Rückgabe Zubehör, wird der Schaden standardmäßig vorläufig angelegt: Der Kunde kann es bis zu dieser Frist nachliefern. Überfällige Nachlieferungen erscheinen auf der Startseite.</p>
        </div>
    </fieldset>

    <div class="border-t border-slate-100 pt-4 dark:border-slate-800">
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Speichern</button>
    </div>
</form>

<?php if (isset($depositSettings) && $depositSettings !== null): ?>
<?php
/** @var \App\Domain\Deposit\DepositSettings $depositSettings */
/** @var array<string, string> $depositErrors */
/** @var array<string, string>|null $depositOld */
$depositErrors ??= [];
$amountOf = static fn (?string $v): string => $v !== null ? number_format((float) $v, 2, ',', '') : '';
$dv = static function (string $key, string $current) use ($depositOld): string {
    return $depositOld !== null ? (string) ($depositOld[$key] ?? '') : $current;
};
$dChecked = static function (string $key, bool $current) use ($depositOld): bool {
    return $depositOld !== null ? ($depositOld[$key] ?? '') === '1' : $current;
};
$dField = static fn (string $key): string => 'mt-1 w-full rounded-md border px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 '
    . (isset($depositErrors[$key]) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700');
$dError = static fn (string $key): string => isset($depositErrors[$key]) ? '<p class="mt-1 text-xs text-red-600 dark:text-red-400">' . e($depositErrors[$key]) . '</p>' : '';
$policy = $dv('issue_policy', $depositSettings->issuePolicy->value);
?>
<form id="kautionen" method="post" action="/einstellungen/kautionen-schaeden/kautionen" class="mt-6 space-y-6 rounded-lg border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
    <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">
    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Kautionen</h2>

    <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
        <input type="checkbox" name="enabled" value="1" class="mt-0.5" <?= $dChecked('enabled', $depositSettings->enabled) ? 'checked' : '' ?>>
        <span><span class="font-medium">Kautionen verwenden</span>
            <span class="block text-xs text-slate-500 dark:text-slate-400">Betrag je Veranstaltung: manueller Betrag &gt; Einstellung am Kunden &gt; Regel der Kundenart &gt; Summe der Kautionen je Stück am Artikel. Eine Kaution ist kein Umsatz.</span></span>
    </label>

    <fieldset class="space-y-2">
        <legend class="text-sm font-semibold text-slate-700 dark:text-slate-300">Ausgabe ohne vollständige Kaution</legend>
        <?php foreach (\App\Domain\Deposit\DepositIssuePolicy::cases() as $case): ?>
            <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                <input type="radio" name="issue_policy" value="<?= e($case->value) ?>" <?= $policy === $case->value ? 'checked' : '' ?>> <?= e($case->label()) ?>
            </label>
        <?php endforeach; ?>
        <?= $dError('issue_policy') ?>
    </fieldset>

    <?php foreach (['private' => ['Privatkunden', $depositSettings->privateRule], 'business' => ['Geschäftskunden', $depositSettings->businessRule]] as $prefix => [$title, $rule]): ?>
        <fieldset class="space-y-3 border-t border-slate-100 pt-4 dark:border-slate-800">
            <legend class="text-sm font-semibold text-slate-700 dark:text-slate-300"><?= e($title) ?></legend>
            <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                <input type="checkbox" name="<?= $prefix ?>_required" value="1" <?= $dChecked($prefix . '_required', $rule->required) ? 'checked' : '' ?>> Kaution erforderlich
            </label>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <?php foreach (['fixed_amount' => ['Pauschale (€)', $rule->fixedAmount, 'leer = Artikel-Summe'], 'rounding' => ['Aufrunden auf (€)', $rule->rounding, 'z. B. 50'], 'min_amount' => ['Mindestens (€)', $rule->minAmount, ''], 'max_amount' => ['Höchstens (€)', $rule->maxAmount, '']] as $key => [$label, $value, $placeholder]): ?>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e($label) ?>
                        <input type="text" inputmode="decimal" name="<?= $prefix ?>_<?= $key ?>" value="<?= e($dv($prefix . '_' . $key, $amountOf($value))) ?>" placeholder="<?= e($placeholder) ?>" class="<?= $dField($prefix . '_' . $key) ?>">
                        <?= $dError($prefix . '_' . $key) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>
    <?php endforeach; ?>

    <fieldset class="space-y-3 border-t border-slate-100 pt-4 dark:border-slate-800">
        <legend class="text-sm font-semibold text-slate-700 dark:text-slate-300">Texte</legend>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Hinweis auf Angebot, Auftragsbestätigung und Ladeliste ({betrag} = Kautionsbetrag)
            <input type="text" name="document_note" maxlength="500" value="<?= e($dv('document_note', (string) $depositSettings->documentNote)) ?>" placeholder="<?= e(\App\Domain\Deposit\DepositSettings::DEFAULT_DOCUMENT_NOTE) ?>" class="<?= $dField('document_note') ?>">
            <?= $dError('document_note') ?>
        </label>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Hinweis beim Erfassen einer Erstattung
            <input type="text" name="refund_hint" maxlength="500" value="<?= e($dv('refund_hint', (string) $depositSettings->refundHint)) ?>" placeholder="<?= e(\App\Domain\Deposit\DepositSettings::DEFAULT_REFUND_HINT) ?>" class="<?= $dField('refund_hint') ?>">
            <?= $dError('refund_hint') ?>
        </label>
        <p class="text-xs text-slate-400 dark:text-slate-500">Leer lassen für den Standardtext. Online-Kautionen nutzen die Zugangsdaten aus „Online-Zahlung“: PayPal merkt den Betrag nur vor, SumUp belastet ihn und erstattet ihn über die Schnittstelle.</p>
    </fieldset>

    <div class="border-t border-slate-100 pt-4 dark:border-slate-800">
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Kautionen speichern</button>
    </div>
</form>
<?php endif; ?>
