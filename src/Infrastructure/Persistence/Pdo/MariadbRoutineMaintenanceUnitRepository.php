<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\RoutineMaintenance\CounterReading;
use App\Domain\RoutineMaintenance\MaintenanceCycle;
use App\Domain\RoutineMaintenance\MaintenanceRmaLink;
use App\Domain\RoutineMaintenance\ReadingSource;
use App\Domain\RoutineMaintenance\RoutineMaintenanceUnitRepositoryInterface;
use App\Domain\RoutineMaintenance\UnitMaintenanceSettings;
use App\Shared\Uuid;
use DateTimeImmutable;
use PDO;

final class MariadbRoutineMaintenanceUnitRepository implements RoutineMaintenanceUnitRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function settingsFor(string $inventoryNumberId): UnitMaintenanceSettings
    {
        $stmt = $this->pdo->prepare('SELECT * FROM inventory_number_maintenance_settings WHERE inventory_number_id = :id');
        $stmt->execute(['id' => $inventoryNumberId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return UnitMaintenanceSettings::none($inventoryNumberId);
        }

        return new UnitMaintenanceSettings(
            $inventoryNumberId,
            (bool) $row['no_hour_meter'],
            $row['fallback_rentals'] !== null ? (int) $row['fallback_rentals'] : null,
            $row['fallback_months'] !== null ? (int) $row['fallback_months'] : null,
        );
    }

    public function saveSettings(UnitMaintenanceSettings $settings): void
    {
        $this->pdo->prepare(
            'INSERT INTO inventory_number_maintenance_settings (inventory_number_id, no_hour_meter, fallback_rentals, fallback_months)
             VALUES (:id, :no_hour_meter, :rentals, :months)
             ON DUPLICATE KEY UPDATE no_hour_meter = VALUES(no_hour_meter), fallback_rentals = VALUES(fallback_rentals), fallback_months = VALUES(fallback_months)'
        )->execute([
            'id' => $settings->inventoryNumberId,
            'no_hour_meter' => (int) $settings->noHourMeter,
            'rentals' => $settings->fallbackRentals,
            'months' => $settings->fallbackMonths,
        ]);
    }

    public function readings(string $inventoryNumberId, ?string $counterId = null): array
    {
        $sql = 'SELECT * FROM hour_counter_readings WHERE inventory_number_id = :id';
        $params = ['id' => $inventoryNumberId];
        if ($counterId !== null) {
            $sql .= ' AND counter_id = :counter';
            $params['counter'] = $counterId;
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY recorded_at, id');
        $stmt->execute($params);

        return array_map(self::hydrateReading(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function findReading(string $id): ?CounterReading
    {
        $stmt = $this->pdo->prepare('SELECT * FROM hour_counter_readings WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? self::hydrateReading($row) : null;
    }

    public function saveReading(CounterReading $reading): void
    {
        $this->pdo->prepare(
            'INSERT INTO hour_counter_readings
                (id, inventory_number_id, counter_id, reading, is_reset, source, rental_id, issued_item_id, rma_id, user_id, user_name, note, recorded_at)
             VALUES (:id, :unit, :counter, :reading, :is_reset, :source, :rental, :issued_item, :rma, :user, :user_name, :note, :recorded_at)'
        )->execute([
            'id' => $reading->id,
            'unit' => $reading->inventoryNumberId,
            'counter' => $reading->counterId,
            'reading' => number_format($reading->value, 1, '.', ''),
            'is_reset' => (int) $reading->isReset,
            'source' => $reading->source->value,
            'rental' => $reading->rentalId,
            'issued_item' => $reading->issuedItemId,
            'rma' => $reading->rmaId,
            'user' => $reading->userId,
            'user_name' => $reading->userName,
            'note' => $reading->note,
            'recorded_at' => $reading->recordedAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function deleteReading(string $id): void
    {
        $this->pdo->prepare('DELETE FROM hour_counter_readings WHERE id = :id')->execute(['id' => $id]);
    }

    public function readingsForIssuedItem(string $issuedItemId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM hour_counter_readings WHERE issued_item_id = :id ORDER BY recorded_at');
        $stmt->execute(['id' => $issuedItemId]);

        return array_map(self::hydrateReading(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function findCycle(string $inventoryNumberId, string $templateId): ?MaintenanceCycle
    {
        $stmt = $this->pdo->prepare('SELECT * FROM routine_maintenance_cycles WHERE inventory_number_id = :unit AND template_id = :template');
        $stmt->execute(['unit' => $inventoryNumberId, 'template' => $templateId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        return new MaintenanceCycle(
            (string) $row['inventory_number_id'],
            (string) $row['template_id'],
            new DateTimeImmutable((string) $row['started_at']),
            $row['baseline_reading'] !== null ? (float) $row['baseline_reading'] : null,
            (string) $row['source'],
        );
    }

    public function saveCycle(MaintenanceCycle $cycle): void
    {
        $this->pdo->prepare(
            'INSERT INTO routine_maintenance_cycles (inventory_number_id, template_id, started_at, baseline_reading, source)
             VALUES (:unit, :template, :started_at, :baseline, :source)
             ON DUPLICATE KEY UPDATE started_at = VALUES(started_at), baseline_reading = VALUES(baseline_reading), source = VALUES(source)'
        )->execute([
            'unit' => $cycle->inventoryNumberId,
            'template' => $cycle->templateId,
            'started_at' => $cycle->startedAt->format('Y-m-d H:i:s'),
            'baseline' => $cycle->baselineReading !== null ? number_format($cycle->baselineReading, 1, '.', '') : null,
            'source' => $cycle->source,
        ]);
    }

    public function rmaLinksForUnit(string $inventoryNumberId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM routine_maintenance_rmas WHERE inventory_number_id = :id ORDER BY created_at DESC');
        $stmt->execute(['id' => $inventoryNumberId]);

        return array_map(self::hydrateLink(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function findRmaLink(string $rmaId): ?MaintenanceRmaLink
    {
        $stmt = $this->pdo->prepare('SELECT * FROM routine_maintenance_rmas WHERE rma_id = :id');
        $stmt->execute(['id' => $rmaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? self::hydrateLink($row) : null;
    }

    public function openRmaLinks(): array
    {
        return array_map(
            self::hydrateLink(...),
            $this->pdo->query('SELECT * FROM routine_maintenance_rmas WHERE completed_at IS NULL ORDER BY created_at')->fetchAll(PDO::FETCH_ASSOC),
        );
    }

    public function saveRmaLink(MaintenanceRmaLink $link): void
    {
        $this->pdo->prepare(
            'INSERT INTO routine_maintenance_rmas (rma_id, inventory_number_id, template_id, trigger_summary, completed_at, created_at)
             VALUES (:rma, :unit, :template, :summary, :completed_at, :created_at)
             ON DUPLICATE KEY UPDATE completed_at = VALUES(completed_at)'
        )->execute([
            'rma' => $link->rmaId,
            'unit' => $link->inventoryNumberId,
            'template' => $link->templateId,
            'summary' => $link->triggerSummary,
            'completed_at' => $link->completedAt?->format('Y-m-d H:i:s'),
            'created_at' => $link->createdAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function countReturnsSince(string $inventoryNumberId, DateTimeImmutable $since): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM rental_issued_items WHERE inventory_number_id = :id AND returned_at > :since');
        $stmt->execute(['id' => $inventoryNumberId, 'since' => $since->format('Y-m-d H:i:s')]);

        return (int) $stmt->fetchColumn();
    }

    public function isConfirmed(string $rentalId, string $inventoryNumberId, string $templateId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM rental_routine_maintenance_confirmations WHERE rental_id = :rental AND inventory_number_id = :unit AND template_id = :template'
        );
        $stmt->execute(['rental' => $rentalId, 'unit' => $inventoryNumberId, 'template' => $templateId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function saveConfirmation(string $rentalId, string $inventoryNumberId, string $templateId, ?string $userId, DateTimeImmutable $at): void
    {
        $this->pdo->prepare(
            'INSERT INTO rental_routine_maintenance_confirmations (id, rental_id, inventory_number_id, template_id, confirmed_by_user_id, confirmed_at)
             VALUES (:id, :rental, :unit, :template, :user, :at)
             ON DUPLICATE KEY UPDATE confirmed_by_user_id = VALUES(confirmed_by_user_id), confirmed_at = VALUES(confirmed_at)'
        )->execute([
            'id' => Uuid::v4(),
            'rental' => $rentalId,
            'unit' => $inventoryNumberId,
            'template' => $templateId,
            'user' => $userId,
            'at' => $at->format('Y-m-d H:i:s'),
        ]);
    }

    public function unitsWithAssignments(?string $articleId = null): array
    {
        $sql = 'SELECT DISTINCT n.id AS inventory_number_id, n.number, a.id AS article_id, a.name AS article_name,
                       m.name AS manufacturer_name, m.is_generic AS manufacturer_generic
                FROM article_routine_maintenances ar
                JOIN routine_maintenance_templates t ON t.id = ar.template_id AND t.is_active = 1
                JOIN articles a ON a.id = ar.article_id AND a.is_active = 1
                JOIN inventory_numbers n ON n.article_id = a.id
                LEFT JOIN manufacturers m ON m.id = a.manufacturer_id
                LEFT JOIN sales s ON s.inventory_number_id = n.id
                WHERE s.id IS NULL AND n.retired_at IS NULL';
        $params = [];
        if ($articleId !== null) {
            $sql .= ' AND a.id = :article';
            $params['article'] = $articleId;
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY n.number');
        $stmt->execute($params);

        return array_map(static fn (array $row) => [
            'inventoryNumberId' => (string) $row['inventory_number_id'],
            'number' => (string) $row['number'],
            'articleId' => (string) $row['article_id'],
            'articleLabel' => MariadbInspectionRepository::articleLabel($row['article_name'], $row['manufacturer_name'], (bool) $row['manufacturer_generic']),
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @param array<string, mixed> $row */
    private static function hydrateReading(array $row): CounterReading
    {
        return new CounterReading(
            id: (string) $row['id'],
            inventoryNumberId: (string) $row['inventory_number_id'],
            counterId: (string) $row['counter_id'],
            value: (float) $row['reading'],
            isReset: (bool) $row['is_reset'],
            source: ReadingSource::tryFrom((string) $row['source']) ?? ReadingSource::Manual,
            rentalId: $row['rental_id'] !== null ? (string) $row['rental_id'] : null,
            issuedItemId: $row['issued_item_id'] !== null ? (string) $row['issued_item_id'] : null,
            rmaId: $row['rma_id'] !== null ? (string) $row['rma_id'] : null,
            userId: $row['user_id'] !== null ? (string) $row['user_id'] : null,
            userName: $row['user_name'] !== null ? (string) $row['user_name'] : null,
            note: $row['note'] !== null ? (string) $row['note'] : null,
            recordedAt: new DateTimeImmutable((string) $row['recorded_at']),
        );
    }

    /** @param array<string, mixed> $row */
    private static function hydrateLink(array $row): MaintenanceRmaLink
    {
        return new MaintenanceRmaLink(
            (string) $row['rma_id'],
            (string) $row['inventory_number_id'],
            (string) $row['template_id'],
            (string) $row['trigger_summary'],
            $row['completed_at'] !== null ? new DateTimeImmutable((string) $row['completed_at']) : null,
            new DateTimeImmutable((string) $row['created_at']),
        );
    }
}
