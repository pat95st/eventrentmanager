<?php
/** @var \App\Domain\Subrental\SubrentalSettings $settings */
/** @var array<string, string> $errors */

use function App\Infrastructure\Http\e;

$error = $errors['reminderDaysBefore'] ?? null;
?>

<div class="mb-6">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Fremdanmietungen</h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">Erinnerungen an die Rückgabe von fremd angemietetem Material an den Lieferanten.</p>
</div>

<form method="post" action="/einstellungen/fremdanmietungen" class="space-y-6 rounded-lg border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
    <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">

    <div>
        <label for="reminder_days_before" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Vorlauf der Erinnerung (Tage vor der Rückgabefrist)</label>
        <input type="number" id="reminder_days_before" name="reminder_days_before" min="0" max="60" value="<?= e((string) $settings->reminderDaysBefore) ?>"
               class="mt-1 w-32 rounded-md border <?= $error !== null ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
        <?php if ($error !== null): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($error) ?></p><?php endif; ?>
        <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">Gilt für das Dashboard-Widget „Rückgaben an Lieferanten“, den Filter „fällige Rückgaben“ und die Erinnerung per E-Mail. Bei überschrittener Frist wird zusätzlich einmal gewarnt.</p>
    </div>

    <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
        <input type="checkbox" name="push_enabled" value="1" class="mt-0.5" <?= $settings->pushEnabled ? 'checked' : '' ?>>
        <span><span class="font-medium">Zusätzlich Push-Benachrichtigungen senden</span>
            <span class="block text-xs text-slate-500 dark:text-slate-400">An alle aktiven Benutzer mit dem Recht „Fremdanmietungen“, sofern Push eingerichtet ist.</span></span>
    </label>

    <p class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600 dark:border-slate-800 dark:bg-slate-800 dark:text-slate-400">
        Der Versand erfolgt per Cronjob, z. B. stündlich: <code>php bin/send-subrental-reminders.php</code>
    </p>

    <div class="border-t border-slate-100 pt-4 dark:border-slate-800">
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Speichern</button>
    </div>
</form>
