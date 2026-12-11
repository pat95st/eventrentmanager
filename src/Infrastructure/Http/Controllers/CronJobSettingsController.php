<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Backup\Query\GetBackupSettings;
use App\Application\Query\QueryBus;
use App\Domain\Backup\BackupSettings;
use App\Infrastructure\Cron\CronJobCatalog;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\View;

/**
 * Settings page "Cronjobs" (System & Integrationen): lists every script that
 * has to be scheduled with cron, with its schedule in crontab format and a
 * ready-to-copy crontab (see CronJobCatalog).
 */
final class CronJobSettingsController
{
    public function __construct(private readonly QueryBus $queries)
    {
    }

    public function index(Request $request): void
    {
        /** @var BackupSettings $backupSettings */
        $backupSettings = $this->queries->ask(new GetBackupSettings());
        CronJobCatalog::ensureLogDirectory();

        echo View::page('settings/cron-jobs', [
            'jobs' => CronJobCatalog::jobs($backupSettings),
            'interpreter' => CronJobCatalog::PHP_INTERPRETER,
            'serverTime' => date('H:i T'),
        ], activeNav: 'settings-cronjobs', title: 'Cronjobs');
    }
}
