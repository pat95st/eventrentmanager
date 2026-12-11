<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\CustomerPortal\CustomerPortalSettings;
use App\Domain\CustomerPortal\CustomerPortalSettingsRepositoryInterface;
use PDO;

final class MariadbCustomerPortalSettingsRepository implements CustomerPortalSettingsRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function get(): CustomerPortalSettings
    {
        $row = $this->pdo->query('SELECT * FROM customer_portal_settings WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return new CustomerPortalSettings();
        }

        return new CustomerPortalSettings(
            enabled: (bool) $row['enabled'],
            publicInquiryEnabled: (bool) $row['public_inquiry_enabled'],
        );
    }

    public function save(CustomerPortalSettings $settings): void
    {
        $this->pdo->prepare(
            'INSERT INTO customer_portal_settings (id, enabled, public_inquiry_enabled) VALUES (1, :enabled, :public)
             ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), public_inquiry_enabled = VALUES(public_inquiry_enabled)'
        )->execute([
            'enabled' => $settings->enabled ? 1 : 0,
            'public' => $settings->publicInquiryEnabled ? 1 : 0,
        ]);
    }
}
