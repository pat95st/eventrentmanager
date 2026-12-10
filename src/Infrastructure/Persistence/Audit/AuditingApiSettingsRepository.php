<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\ApiSettings;
use App\Domain\Settings\ApiSettingsRepositoryInterface;
use DateTimeImmutable;
use PDO;

/**
 * Audit log decorator for the settings table api_settings (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingApiSettingsRepository implements ApiSettingsRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly ApiSettingsRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'api_settings',
            singleton: 'api_settings',
        );
    }

    public function get(): ApiSettings
    {
        return $this->inner->get();
    }

    public function save(ApiSettings $settings): void
    {
        $this->table->saveSingleton(fn () => $this->inner->save($settings));
    }

    public function recordRedisError(?string $error, DateTimeImmutable $at): void
    {
        $this->inner->recordRedisError($error, $at);
    }
}
