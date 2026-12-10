<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\AiAdImageSettings;
use App\Domain\Settings\AiAdImageSettingsRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the settings table ai_ad_image_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingAiAdImageSettingsRepository implements AiAdImageSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly AiAdImageSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'ai_ad_image_settings',
            singleton: 'ai_ad_image_settings',
        );
    }

    public function get(): AiAdImageSettings
    {
        return $this->inner->get();
    }

    public function save(AiAdImageSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }
}
