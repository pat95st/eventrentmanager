<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\PriceTierRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the price tiers (day count => percentage).
 * Reads are delegated unchanged.
 */
final class AuditingPriceTierRepository implements PriceTierRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly PriceTierRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::SETTINGS,
            'price_tiers',
            children: [
                'price_tiers' => ['table' => 'price_tiers', 'fk' => null, 'order' => 'day_count', 'key' => 'day_count'],
            ],
            singleton: 'price_tiers',
        );
    }

    /**
     * @return PriceTier[] sortiert nach Tagen aufsteigend, beginnend bei Tag 1; Anzahl variiert (siehe PriceTier::MAX_DAY_COUNT)
     */
    public function getAll(): array
    {
        return $this->inner->getAll();
    }

    /**
     * @param PriceTier[] $tiers ersetzt die komplette bisherige Staffelung (auch bei einer Verkürzung, z. B. wenn die Anzahl Staffel-Tage reduziert wird)
     */
    public function saveAll(array $tiers): void
    {
        $this->table->saveChildren('price_tiers', 'price_tiers', fn () => $this->inner->saveAll($tiers));
    }
}
