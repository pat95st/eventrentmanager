<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\RoutineMaintenance\RoutineMaintenanceSettings;
use App\Domain\RoutineMaintenance\RoutineMaintenanceSettingsRepositoryInterface;
use DateTimeImmutable;
use PDO;

final class MariadbRoutineMaintenanceSettingsRepository implements RoutineMaintenanceSettingsRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function get(): RoutineMaintenanceSettings
    {
        $row = $this->pdo->query('SELECT * FROM routine_maintenance_settings WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return new RoutineMaintenanceSettings(false, [], [], null, null);
        }
        $split = static fn (?string $v): array => array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $v) ?: []), static fn ($x) => $x !== ''));

        return new RoutineMaintenanceSettings(
            digestEnabled: (bool) $row['digest_enabled'],
            digestUserIds: $split($row['digest_user_ids']),
            digestEmails: $split($row['digest_emails']),
            digestLastSentOn: $row['digest_last_sent_on'] !== null ? new DateTimeImmutable((string) $row['digest_last_sent_on']) : null,
            lastCheckAt: $row['last_check_at'] !== null ? new DateTimeImmutable((string) $row['last_check_at']) : null,
        );
    }

    public function save(RoutineMaintenanceSettings $settings): void
    {
        $this->pdo->prepare(
            'INSERT INTO routine_maintenance_settings (id, digest_enabled, digest_user_ids, digest_emails, digest_last_sent_on, last_check_at)
             VALUES (1, :enabled, :user_ids, :emails, :last_sent, :last_check)
             ON DUPLICATE KEY UPDATE digest_enabled = VALUES(digest_enabled), digest_user_ids = VALUES(digest_user_ids),
                digest_emails = VALUES(digest_emails), digest_last_sent_on = VALUES(digest_last_sent_on), last_check_at = VALUES(last_check_at)'
        )->execute([
            'enabled' => (int) $settings->digestEnabled,
            'user_ids' => $settings->digestUserIds !== [] ? implode(',', $settings->digestUserIds) : null,
            'emails' => $settings->digestEmails !== [] ? implode("\n", $settings->digestEmails) : null,
            'last_sent' => $settings->digestLastSentOn?->format('Y-m-d'),
            'last_check' => $settings->lastCheckAt?->format('Y-m-d H:i:s'),
        ]);
    }
}
