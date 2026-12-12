<?php

declare(strict_types=1);

namespace App\Infrastructure\Cron;

use App\Domain\Backup\BackupSettings;
use App\Shared\ProjectPaths;

/**
 * Central list of all scripts in bin/ that have to be scheduled with the
 * system's cron daemon, together with their recommended schedule (crontab
 * format). Shown on Einstellungen → System & Integrationen → Cronjobs, so the
 * administrator can copy the complete crontab in one go.
 *
 * Paths are determined at runtime (ProjectPaths) so the lines are valid on
 * whichever server the application is deployed to.
 */
final class CronJobCatalog
{
    /** PHP interpreter used in the crontab lines (as reported by `which php`). */
    public const PHP_INTERPRETER = '/usr/bin/php';

    /**
     * @return list<array{script: string, log: string, schedule: string, label: string, description: string, settingsHref: ?string, scriptPath: string, logPath: string, line: string}>
     */
    public static function jobs(BackupSettings $backupSettings): array
    {
        $job = static fn (string $script, string $schedule, string $label, string $description, ?string $settingsHref, ?string $log = null): array => [
            'script' => $script,
            'log' => $log ?? $script,
            'schedule' => $schedule,
            'label' => $label,
            'description' => $description,
            'settingsHref' => $settingsHref,
        ];

        $definitions = [
            $job('import-receipt-emails', '*/5 * * * *', 'Beleg-Posteingang', 'Holt neue Belege aus dem E-Mail-Postfach ab (alle 5 Minuten).', '/einstellungen/mailserver', 'receipt-emails'),
            $job('send-rental-reminders', '0 * * * *', 'Abhol-/Rückgabe-Erinnerungen', 'Erinnert Kunden an Abholung, Rückgabe und Checkliste (stündlich, Vorlauf in Stunden).', '/einstellungen/erinnerungen', 'rental-reminders'),
            $job('send-technician-reminders', '15 * * * *', 'Techniker-Erinnerungen', 'Erinnert Techniker an offene Anfragen (stündlich).', '/einstellungen/techniker', 'technician-reminders'),
            $job('send-subrental-reminders', '20 * * * *', 'Rückgaben an Lieferanten', 'Erinnert an fällige Rückgaben von fremd angemietetem Material (stündlich).', '/einstellungen/fremdanmietungen', 'subrental-reminders'),
            $job('send-dunning-notices', '30 2 * * *', 'Mahnwesen', 'Versendet fällige Mahnungen automatisch (täglich nachts).', '/einstellungen/mahnwesen', 'dunning-notices'),
            $job('run-automatic-backup', $backupSettings->cronSchedule(), 'Automatische Sicherung', 'Überträgt die Sicherungs-ZIP auf die Speicherziele (Rhythmus laut Einstellungen → Sicherung).', '/einstellungen/sicherung', 'automatic-backup'),
            $job('audit-log', '45 3 * * *', 'Änderungsprotokoll', 'Prüft die Hash-Kette und löscht Einträge nach Ablauf der Aufbewahrungsfrist (täglich).', null),
            $job('send-datev-export', '15 6 * * *', 'DATEV-Export', 'Schickt den abgeschlossenen Zeitraum an den Steuerberater (täglich, versendet nur ab dem eingestellten Tag).', '/einstellungen/integrationen', 'datev-export'),
            $job('check-routine-maintenance', '30 6 * * *', 'Routine-Wartungen', 'Prüft fällige Routine-Wartungen und verschickt die Übersicht (täglich).', '/einstellungen/routine-wartungen/uebersicht', 'routine-maintenance'),
            $job('send-inspection-digest', '0 7 * * *', 'Wochenübersicht der Prüfungen', 'Verschickt die Wochenübersicht am gewählten Wochentag (täglich aufrufen).', '/einstellungen/pruefungen/wochenuebersicht', 'inspection-digest'),
            $job('send-invoice-due-reminders', '0 8 * * *', 'Fälligkeits-Erinnerungen', 'Erinnert Kunden vor Fälligkeit einer Rechnung (täglich morgens).', '/einstellungen/rechnungserinnerungen', 'invoice-due-reminders'),
        ];

        $logDirectory = ProjectPaths::rootDirectory() . '/storage/logs';

        return array_map(static function (array $definition) use ($logDirectory): array {
            $scriptPath = ProjectPaths::rootDirectory() . '/bin/' . $definition['script'] . '.php';
            $resolved = realpath($scriptPath);
            $scriptPath = $resolved !== false ? $resolved : $scriptPath;
            $logPath = $logDirectory . '/' . $definition['log'] . '.log';

            return $definition + [
                'scriptPath' => $scriptPath,
                'logPath' => $logPath,
                'line' => self::line($definition['schedule'], $scriptPath, $logPath),
            ];
        }, $definitions);
    }

    /** One complete crontab line: schedule, interpreter, script and log redirect. */
    public static function line(string $schedule, string $scriptPath, string $logPath): string
    {
        return $schedule . ' ' . self::PHP_INTERPRETER . ' ' . self::shellPath($scriptPath)
            . ' >> ' . self::shellPath($logPath) . ' 2>&1';
    }

    /** Creates storage/logs if missing; the shell redirect in the cron line fails otherwise. */
    public static function ensureLogDirectory(): void
    {
        $logDirectory = ProjectPaths::rootDirectory() . '/storage/logs';
        if (!is_dir($logDirectory)) {
            @mkdir($logDirectory, 0775, true);
        }
    }

    private static function shellPath(string $path): string
    {
        return preg_match('#^[A-Za-z0-9_./-]+$#', $path) === 1 ? $path : escapeshellarg($path);
    }
}
