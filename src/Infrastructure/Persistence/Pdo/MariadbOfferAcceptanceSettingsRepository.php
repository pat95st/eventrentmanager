<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Offer\OfferAcceptanceSettings;
use App\Domain\Offer\OfferAcceptanceSettingsRepositoryInterface;
use PDO;

final class MariadbOfferAcceptanceSettingsRepository implements OfferAcceptanceSettingsRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function get(): OfferAcceptanceSettings
    {
        $row = $this->pdo->query('SELECT * FROM offer_acceptance_settings WHERE id = 1')->fetch();
        if ($row === false) {
            return new OfferAcceptanceSettings();
        }

        return new OfferAcceptanceSettings(
            defaultOnlineAcceptanceEnabled: (bool) $row['default_online_acceptance_enabled'],
            notificationEmail: $row['notification_email'],
            pdfQrCodeEnabled: (bool) ($row['pdf_qr_code_enabled'] ?? true),
        );
    }

    public function save(OfferAcceptanceSettings $settings): void
    {
        $this->pdo->prepare(
            'INSERT INTO offer_acceptance_settings (id, default_online_acceptance_enabled, notification_email, pdf_qr_code_enabled)
             VALUES (1, :enabled, :email, :qr)
             ON DUPLICATE KEY UPDATE default_online_acceptance_enabled = :enabled2, notification_email = :email2,
                 pdf_qr_code_enabled = :qr2'
        )->execute([
            'enabled' => $settings->defaultOnlineAcceptanceEnabled ? 1 : 0,
            'email' => $settings->notificationEmail,
            'enabled2' => $settings->defaultOnlineAcceptanceEnabled ? 1 : 0,
            'email2' => $settings->notificationEmail,
            'qr' => $settings->pdfQrCodeEnabled ? 1 : 0,
            'qr2' => $settings->pdfQrCodeEnabled ? 1 : 0,
        ]);
    }
}
