<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Costing\CostingSettings;
use App\Domain\Costing\CostingSettingsRepositoryInterface;
use PDO;

/** Singleton row costing_settings (migration 203). */
final class MariadbCostingSettingsRepository implements CostingSettingsRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function get(): CostingSettings
    {
        $row = $this->pdo->query('SELECT default_hourly_rate, default_daily_rate, standard_hours_per_day FROM costing_settings WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return new CostingSettings();
        }

        return new CostingSettings(
            $row['default_hourly_rate'] !== null ? (string) $row['default_hourly_rate'] : null,
            $row['default_daily_rate'] !== null ? (string) $row['default_daily_rate'] : null,
            (string) $row['standard_hours_per_day'],
        );
    }

    public function save(CostingSettings $settings): void
    {
        $this->pdo->prepare(
            'INSERT INTO costing_settings (id, default_hourly_rate, default_daily_rate, standard_hours_per_day)
             VALUES (1, :hourly, :daily, :hours)
             ON DUPLICATE KEY UPDATE default_hourly_rate = VALUES(default_hourly_rate),
                                     default_daily_rate = VALUES(default_daily_rate),
                                     standard_hours_per_day = VALUES(standard_hours_per_day)'
        )->execute([
            'hourly' => $settings->defaultHourlyRate,
            'daily' => $settings->defaultDailyRate,
            'hours' => $settings->standardHoursPerDay,
        ]);
    }
}
