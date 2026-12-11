<?php
/**
 * Settings of the evaluations (migration 203): internal cost rates of the
 * staff for the contribution margin per event.
 *
 * @var \App\Domain\Costing\CostingSettings $settings
 * @var array<string, string> $errors
 * @var array<string, mixed> $old
 */

use function App\Infrastructure\Http\e;

$money = static fn (?string $value): string => $value !== null ? number_format((float) $value, 2, ',', '.') : '';
$val = static fn (string $key, string $fallback): string => array_key_exists($key, $old) && is_scalar($old[$key]) ? (string) $old[$key] : $fallback;
$inputClass = static fn (bool $error): string => 'w-full rounded-md border ' . ($error ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700') . ' px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:bg-slate-900';
$fields = [
    ['default_hourly_rate', 'Standard-Kostensatz je Stunde', $money($settings->defaultHourlyRate), '€', 'Interne Kosten einer Arbeitsstunde (netto, z. B. Lohn inkl. Nebenkosten).'],
    ['default_daily_rate', 'Standard-Kostensatz je Tag', $money($settings->defaultDailyRate), '€', 'Interne Kosten eines Arbeitstags. Leer = Stundensatz × Standardstunden.'],
    ['standard_hours_per_day', 'Standardstunden je Tag', rtrim(rtrim(number_format((float) $settings->standardHoursPerDay, 2, ',', ''), '0'), ','), 'h', 'Rechnet zwischen Stunden- und Tagessatz um, z. B. für den Planwert eines Technikers mit Stundensatz.'],
];
?>

<div class="mb-6">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Auswertungen</h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">Grundlagen für den Deckungsbeitrag je Veranstaltung.</p>
</div>

<div class="mb-6 rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-300">
    Personalkosten werden mit dem eigenen Kostensatz des Technikers berechnet (Benutzerverwaltung › Benutzer bearbeiten), sonst mit den Standardsätzen unten.
    Erfasste Arbeitszeit behält den Satz, der beim Speichern galt. Fahrtkosten nutzen die Kosten je km der Fahrzeuge, die Abnutzung die Nutzungsdauer aus den
    <a href="/einstellungen/abschreibungen" class="text-brand-700 underline dark:text-brand-400">Abschreibungen</a>.
    <a href="/berichte/deckungsbeitrag" class="text-brand-700 underline dark:text-brand-400">Zur Auswertung</a>
</div>

<form method="post" action="/einstellungen/auswertungen" class="space-y-6">
    <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">

    <div class="space-y-5 rounded-lg border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300">Personalkosten</h2>
        <?php foreach ($fields as [$name, $label, $value, $unit, $hint]): ?>
            <div>
                <label for="<?= e($name) ?>" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e($label) ?></label>
                <div class="mt-1 flex max-w-[12rem] items-center gap-1">
                    <input type="text" inputmode="decimal" id="<?= e($name) ?>" name="<?= e($name) ?>" value="<?= e($val($name, $value)) ?>" class="<?= $inputClass(isset($errors[$name])) ?>">
                    <span class="text-sm text-slate-500 dark:text-slate-400"><?= e($unit) ?></span>
                </div>
                <p class="mt-1 text-xs text-slate-400 dark:text-slate-500"><?= e($hint) ?></p>
                <?php if (isset($errors[$name])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors[$name]) ?></p><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="form-actions flex items-center gap-3">
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Speichern</button>
    </div>
</form>
