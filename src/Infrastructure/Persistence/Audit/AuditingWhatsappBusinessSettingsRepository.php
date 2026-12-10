<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\WhatsappBusinessSettings;
use App\Domain\Settings\WhatsappBusinessSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table whatsapp_business_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingWhatsappBusinessSettingsRepository implements WhatsappBusinessSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly WhatsappBusinessSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'whatsapp_business_settings',
            singleton: 'whatsapp_business_settings',
        );
    }

    public function get(): WhatsappBusinessSettings
    {
        return $this->inner->get();
    }

    public function save(WhatsappBusinessSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
