<?php
/** @var \App\Domain\Inspection\InspectionSettings $settings */
/** @var \App\Domain\User\User[] $users */

use App\Infrastructure\Http\Csrf;
use function App\Infrastructure\Http\e;

$weekdays = [1 => 'Montag', 2 => 'Dienstag', 3 => 'Mittwoch', 4 => 'Donnerstag', 5 => 'Freitag', 6 => 'Samstag', 7 => 'Sonntag'];
$input = 'mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-900';
$label = 'block text-xs font-medium text-slate-600 dark:text-slate-400';
?>
<div class="mb-6">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Wochenübersicht Prüfungen</h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">Optional verschickt die Software einmal pro Woche eine E-Mail mit allen Prüfungen, die bald fällig, abgelaufen, noch nicht durchgeführt oder nicht bestanden sind. „Bald fällig“ richtet sich nach der Vorlaufzeit des jeweiligen Prüfungstyps.</p>
</div>

<form method="post" action="/einstellungen/pruefungen/wochenuebersicht" class="space-y-4 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
    <input type="hidden" name="csrf_token" value="<?= e(Csrf::token()) ?>">
    <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><input type="checkbox" name="digest_enabled" value="1" <?= $settings->digestEnabled ? 'checked' : '' ?>> Wochenübersicht verschicken</label>
    <div style="max-width:16rem">
        <label class="<?= $label ?>">Wochentag</label>
        <select name="digest_weekday" class="<?= $input ?>">
            <?php foreach ($weekdays as $number => $name): ?>
                <option value="<?= $number ?>" <?= $settings->digestWeekday === $number ? 'selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <fieldset>
        <legend class="<?= $label ?>">Empfänger</legend>
        <div class="mt-1 grid grid-cols-1 gap-1 sm:grid-cols-2">
            <?php foreach ($users as $user): ?>
                <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><input type="checkbox" name="digest_user_ids[]" value="<?= e($user->id) ?>" <?= in_array($user->id, $settings->digestUserIds, true) ? 'checked' : '' ?>> <?= e($user->displayName()) ?> <span class="text-xs text-slate-400"><?= e($user->email) ?></span></label>
            <?php endforeach; ?>
        </div>
    </fieldset>
    <div>
        <label class="<?= $label ?>">Weitere E-Mail-Adressen (durch Komma oder Zeilenumbruch getrennt)</label>
        <textarea name="digest_emails" rows="2" class="<?= $input ?>"><?= e(implode("\n", $settings->digestEmails)) ?></textarea>
    </div>
    <p class="text-xs text-slate-500 dark:text-slate-400">
        Der Versand läuft über das Cron-Skript <code>bin/send-inspection-digest.php</code> (z. B. täglich um 7 Uhr: <code>0 7 * * * php /pfad/zur/app/bin/send-inspection-digest.php</code>). Es verschickt die Übersicht nur am gewählten Wochentag und höchstens einmal pro Tag.
        <?php if ($settings->digestLastSentOn !== null): ?>Zuletzt verschickt am <?= e($settings->digestLastSentOn->format('d.m.Y')) ?>.<?php endif; ?>
    </p>
    <div class="text-right"><button type="submit" class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700">Speichern</button></div>
</form>
