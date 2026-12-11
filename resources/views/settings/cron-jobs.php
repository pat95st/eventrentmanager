<?php
/**
 * Settings page "Cronjobs": all scripts that have to be scheduled with cron,
 * their schedule in crontab format and the complete crontab to copy.
 *
 * @var list<array{script: string, log: string, schedule: string, label: string, description: string, settingsHref: ?string, scriptPath: string, logPath: string, line: string}> $jobs
 * @var string $interpreter
 * @var string $serverTime
 */

use function App\Infrastructure\Http\e;

$crontab = implode("\n", array_map(
    static fn (array $job): string => '# ' . $job['label'] . "\n" . $job['line'],
    $jobs,
));
?>
<div class="mb-6">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Cronjobs</h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">
        Diese Aufgaben laufen nicht bei Seitenaufrufen, sondern müssen auf dem Server per Cronjob eingerichtet werden.
        Die Zeiten sind im Crontab-Format angegeben (Minute, Stunde, Tag, Monat, Wochentag).
    </p>
</div>

<div class="mb-6 overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
        <thead class="bg-slate-50 text-left text-xs font-medium uppercase tracking-wide text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
            <tr>
                <th class="px-4 py-2">Aufgabe</th>
                <th class="px-4 py-2">Zeitplan (Crontab)</th>
                <th class="px-4 py-2">Skript</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <?php foreach ($jobs as $job): ?>
                <tr class="align-top">
                    <td class="px-4 py-3">
                        <div class="font-medium text-slate-900 dark:text-slate-100">
                            <?php if ($job['settingsHref'] !== null): ?>
                                <a href="<?= e($job['settingsHref']) ?>" class="hover:text-brand-600 hover:underline"><?= e($job['label']) ?></a>
                            <?php else: ?>
                                <?= e($job['label']) ?>
                            <?php endif; ?>
                        </div>
                        <div class="mt-0.5 text-xs text-slate-500 dark:text-slate-400"><?= e($job['description']) ?></div>
                    </td>
                    <td class="whitespace-nowrap px-4 py-3"><code class="rounded bg-slate-100 px-2 py-1 text-xs text-slate-700 dark:bg-slate-800 dark:text-slate-300"><?= e($job['schedule']) ?></code></td>
                    <td class="px-4 py-3"><code class="break-all text-xs text-slate-600 dark:text-slate-400">bin/<?= e($job['script']) ?>.php</code></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="rounded-md border border-amber-200 bg-amber-50 p-4 dark:border-amber-900 dark:bg-amber-950/40">
    <h2 class="mb-2 text-sm font-semibold text-amber-800 dark:text-amber-300">Crontab einrichten</h2>
    <p class="mb-3 text-xs text-amber-700 dark:text-amber-400">
        Auf dem Server „crontab -e“ aufrufen (als Benutzer, unter dem auch die Anwendung läuft) und die folgenden Zeilen eintragen:
    </p>
    <pre class="select-all overflow-x-auto whitespace-pre rounded bg-white px-3 py-2 text-xs text-slate-700 dark:bg-slate-900 dark:text-slate-300"><?= e($crontab) ?></pre>
    <ul class="mt-2 list-disc space-y-1 pl-5 text-xs text-amber-700 dark:text-amber-400">
        <li>Interpreter: <code><?= e($interpreter) ?></code> (Ausgabe von „which php“). Liegt PHP auf dem Server woanders, den Pfad entsprechend anpassen.</li>
        <li>Die Zeiten beziehen sich auf die Serverzeit (aktuell <?= e($serverTime) ?>).</li>
        <li>Der Zeitplan der automatischen Sicherung folgt den Einstellungen unter „Sicherung“; nach einer Änderung dort die Zeile in der Crontab ebenfalls anpassen.</li>
        <li>Ist eine Funktion in ihren Einstellungen deaktiviert, beendet sich das zugehörige Skript in der Regel ohne weitere Aktion; die Zeile kann trotzdem eingetragen bleiben.</li>
    </ul>
</div>
