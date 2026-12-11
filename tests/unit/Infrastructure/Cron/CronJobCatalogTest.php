<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Cron;

use App\Domain\Backup\BackupInterval;
use App\Domain\Backup\BackupSettings;
use App\Infrastructure\Cron\CronJobCatalog;
use App\Shared\ProjectPaths;
use Codeception\Test\Unit;

final class CronJobCatalogTest extends Unit
{
    public function testEveryListedScriptExists(): void
    {
        foreach (CronJobCatalog::jobs(new BackupSettings()) as $job) {
            self::assertFileExists(ProjectPaths::rootDirectory() . '/bin/' . $job['script'] . '.php');
        }
    }

    public function testSchedulesUseFiveCrontabFields(): void
    {
        foreach (CronJobCatalog::jobs(new BackupSettings()) as $job) {
            self::assertCount(5, explode(' ', $job['schedule']), $job['script']);
        }
    }

    public function testLinesUseInterpreterScriptAndLog(): void
    {
        foreach (CronJobCatalog::jobs(new BackupSettings()) as $job) {
            self::assertStringStartsWith($job['schedule'] . ' /usr/bin/php ', $job['line']);
            self::assertStringContainsString('/bin/' . $job['script'] . '.php >> ', $job['line']);
            self::assertStringEndsWith('/storage/logs/' . $job['log'] . '.log 2>&1', $job['line']);
        }
    }

    public function testBackupScheduleFollowsSettings(): void
    {
        $settings = new BackupSettings(interval: BackupInterval::Weekly, hour: 4, minute: 5, weekday: 7);
        $backup = array_values(array_filter(
            CronJobCatalog::jobs($settings),
            static fn (array $job): bool => $job['script'] === 'run-automatic-backup',
        ));

        self::assertCount(1, $backup);
        self::assertSame('5 4 * * 0', $backup[0]['schedule']);
    }
}
