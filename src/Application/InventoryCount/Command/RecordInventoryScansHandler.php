<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryCount\InventoryCountItemCategory;
use App\Domain\InventoryCount\InventoryCountReadModelInterface;
use App\Domain\InventoryCount\InventoryCountRepositoryInterface;
use App\Domain\InventoryCount\InventoryCountScan;
use App\Domain\InventoryCount\InventoryReconciliation;
use App\Domain\InventoryCount\InventoryUnitSnapshot;
use App\Shared\Uuid;
use DateTimeImmutable;

final class RecordInventoryScansHandler implements CommandHandlerInterface
{
    private const MAX_BATCH = 500;

    public function __construct(
        private readonly InventoryCountRepositoryInterface $counts,
        private readonly InventoryCountReadModelInterface $units,
    ) {
    }

    /** @return InventoryScanResult[] */
    public function handle(CommandInterface $command): array
    {
        assert($command instanceof RecordInventoryScans);

        $count = $this->counts->findById($command->inventoryCountId)
            ?? throw new NotFoundException('Inventur wurde nicht gefunden.');
        // Scans that arrive after closing (e.g. from the offline queue) are refused, not dropped silently.
        $count->assertOpen();
        if (count($command->scans) > self::MAX_BATCH) {
            throw new ValidationException(['scans' => 'Zu viele Scans auf einmal (höchstens ' . self::MAX_BATCH . ').']);
        }

        $now = new DateTimeImmutable();
        $results = [];
        foreach ($command->scans as $raw) {
            $code = mb_substr(strtoupper(trim($raw['code'])), 0, 255);
            if ($code === '') {
                continue;
            }
            $clientId = isset($raw['client_id']) && preg_match('/^[A-Za-z0-9-]{8,64}$/', $raw['client_id']) === 1
                ? $raw['client_id']
                : null;
            $unitId = $this->units->findUnitIdByCode($code);
            $scan = new InventoryCountScan(
                id: Uuid::v4(),
                inventoryCountId: $count->id,
                code: $code,
                inventoryNumberId: $unitId,
                clientScanId: $clientId,
                scannedAt: $this->scannedAt($raw['scanned_at'] ?? null, $count->startedAt, $now),
                receivedAt: $now,
                userId: $command->actor->userId,
                userName: $command->actor->name,
            );
            $stored = $this->counts->addScan($scan);

            $unit = $unitId !== null ? ($this->units->unitsByIds([$unitId])[$unitId] ?? null) : null;
            if ($unit === null) {
                $results[] = new InventoryScanResult($clientId, $code, InventoryCountItemCategory::Unknown->value, null, null, 'Unbekannter Code – wird im Abgleich aufgeführt.', !$stored);
                continue;
            }
            $category = InventoryReconciliation::categorizeScanned($count, $unit);
            $results[] = new InventoryScanResult($clientId, $code, $category->value, $unit->id, $unit->articleLabel, $this->message($category, $unit), !$stored);
        }

        return $results;
    }

    private function message(InventoryCountItemCategory $category, InventoryUnitSnapshot $unit): string
    {
        return match ($category) {
            InventoryCountItemCategory::Found => 'Gefunden.',
            InventoryCountItemCategory::WrongLocation => 'Falscher Ort – Soll-Lager: ' . ($unit->warehouseName ?? '?') . '.',
            InventoryCountItemCategory::NoWarehouse => 'Noch ohne Soll-Lager – kann beim Abschluss zugeordnet werden.',
            InventoryCountItemCategory::Reappeared => 'Ausgemustertes Exemplar wieder aufgetaucht.',
            InventoryCountItemCategory::Inconsistent => 'Unstimmigkeit: laut System ' . InventoryUnitSnapshot::absenceLabel($unit->absenceReason()) . '.',
            default => $category->label() . '.',
        };
    }

    /** Client time of the scan (offline queue); falls back to now if missing or implausible. */
    private function scannedAt(mixed $raw, DateTimeImmutable $startedAt, DateTimeImmutable $now): DateTimeImmutable
    {
        if (!is_string($raw) || $raw === '') {
            return $now;
        }
        try {
            $parsed = (new DateTimeImmutable($raw))->setTimezone($now->getTimezone());
        } catch (\Exception) {
            return $now;
        }
        if ($parsed > $now->modify('+5 minutes') || $parsed < $startedAt->modify('-5 minutes')) {
            return $now;
        }

        return $parsed;
    }
}
