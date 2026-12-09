<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Inspection\InspectionSettings;
use App\Domain\Inspection\InspectionSettingsRepositoryInterface;
use DateTimeImmutable;
use PDO;

final class MariadbInspectionSettingsRepository implements InspectionSettingsRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function get(): InspectionSettings
    {
        $row = $this->pdo->query('SELECT * FROM inspection_settings WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return new InspectionSettings(false, 1, [], [], null);
        }
        $split = static fn (?string $v): array => array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $v) ?: []), static fn ($x) => $x !== ''));

        return new InspectionSettings(
            digestEnabled: (bool) $row['digest_enabled'],
            digestWeekday: max(1, min(7, (int) $row['digest_weekday'])),
            digestUserIds: $split($row['digest_user_ids']),
            digestEmails: $split($row['digest_emails']),
            digestLastSentOn: $row['digest_last_sent_on'] !== null ? new DateTimeImmutable($row['digest_last_sent_on']) : null,
        );
    }

    public function save(InspectionSettings $settings): void
    {
        $this->pdo->prepare(
            'INSERT INTO inspection_settings (id, digest_enabled, digest_weekday, digest_user_ids, digest_emails, digest_last_sent_on)
             VALUES (1, :enabled, :weekday, :user_ids, :emails, :last_sent)
             ON DUPLICATE KEY UPDATE digest_enabled = VALUES(digest_enabled), digest_weekday = VALUES(digest_weekday),
                digest_user_ids = VALUES(digest_user_ids), digest_emails = VALUES(digest_emails), digest_last_sent_on = VALUES(digest_last_sent_on)'
        )->execute([
            'enabled' => (int) $settings->digestEnabled,
            'weekday' => $settings->digestWeekday,
            'user_ids' => $settings->digestUserIds !== [] ? implode(',', $settings->digestUserIds) : null,
            'emails' => $settings->digestEmails !== [] ? implode("\n", $settings->digestEmails) : null,
            'last_sent' => $settings->digestLastSentOn?->format('Y-m-d'),
        ]);
    }
}
