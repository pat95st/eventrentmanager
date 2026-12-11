<?php
/** @var \App\Domain\RoutineMaintenance\RoutineMaintenanceSettings $settings */
/** @var \App\Domain\User\User[] $users */

use App\Infrastructure\Http\Csrf;
use function App\Infrastructure\Http\e;

$input = 'mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-900';
$label = 'block text-xs font-medium text-slate-600 dark:text-slate-400';
?>
<div class="mb-6">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Tägliche Übersicht Routine-Wartungen</h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">Optional verschickt die Software einmal am Tag eine E-Mail mit den automatisch angelegten Wartungsvorgängen und allen Routine-Wartungen, die fällig, in Arbeit oder bald fällig sind. Bei der einzelnen Rückgabe wird bewusst keine E-Mail verschickt.</p>
</div>

<form method="post" action="/einstellungen/routine-wartungen/uebersicht" class="space-y-4 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
    <input type="hidden" name="csrf_token" value="<?= e(Csrf::token()) ?>">
    <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><input type="checkbox" name="digest_enabled" value="1" <?= $settings->digestEnabled ? 'checked' : '' ?>> Tägliche Übersicht verschicken</label>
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
        Prüfung und Versand laufen über das Cron-Skript <code>bin/check-routine-maintenance.php</code> (z. B. täglich um 6:30 Uhr: <code>30 6 * * * php /pfad/zur/app/bin/check-routine-maintenance.php</code>). Die Übersicht wird höchstens einmal pro Tag verschickt.
        <?php if ($settings->digestLastSentOn !== null): ?>Zuletzt verschickt am <?= e($settings->digestLastSentOn->format('d.m.Y')) ?>.<?php endif; ?>
    </p>
    <div class="text-right"><button type="submit" class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700">Speichern</button></div>
</form>
