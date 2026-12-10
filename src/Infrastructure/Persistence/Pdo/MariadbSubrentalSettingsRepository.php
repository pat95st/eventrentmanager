<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Subrental\SubrentalSettings;
use App\Domain\Subrental\SubrentalSettingsRepositoryInterface;
use PDO;

final class MariadbSubrentalSettingsRepository implements SubrentalSettingsRepositoryInterface
{
    private ?SubrentalSettings $cached = null;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function get(): SubrentalSettings
    {
        if ($this->cached !== null) {
            return $this->cached;
        }
        try {
            $row = $this->pdo->query('SELECT * FROM subrental_settings WHERE id = 1')->fetch();
        } catch (\PDOException) {
            return new SubrentalSettings(); // migration 198 not applied yet
        }
        if ($row === false) {
            return $this->cached = new SubrentalSettings();
        }

        return $this->cached = new SubrentalSettings(
            reminderDaysBefore: (int) $row['reminder_days_before'],
            pushEnabled: (bool) $row['push_enabled'],
        );
    }

    public function save(SubrentalSettings $settings): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO subrental_settings (id, reminder_days_before, push_enabled) VALUES (1, :days, :push)
             ON DUPLICATE KEY UPDATE reminder_days_before = VALUES(reminder_days_before), push_enabled = VALUES(push_enabled)'
        );
        $stmt->execute(['days' => $settings->reminderDaysBefore, 'push' => $settings->pushEnabled ? 1 : 0]);
        $this->cached = $settings;
    }
}
