<?php

declare(strict_types=1);

namespace App\Domain\InventoryCount;

use App\Domain\Exception\ValidationException;
use DateTimeImmutable;

/**
 * One inventory count ("Inventurlauf") of a warehouse (migration 202).
 *
 * While open, units are scanned (InventoryCountScan) and the target/actual
 * reconciliation is computed live. Closing freezes the reconciliation as
 * InventoryCountItem rows; write-offs, relocations and reinstatements are
 * then done from those rows. A closed or cancelled count cannot be reopened.
 */
final class InventoryCount
{
    public function __construct(
        public readonly string $id,
        public ?string $warehouseId, // null once the warehouse was deleted
        public readonly string $warehouseName, // snapshot for the log
        public InventoryCountStatus $status,
        public readonly int $notSeenMonths,
        public readonly ?string $note,
        public readonly DateTimeImmutable $startedAt,
        public readonly ?string $startedByUserId,
        public readonly ?string $startedByName,
        public ?DateTimeImmutable $closedAt = null,
        public ?string $closedByUserId = null,
        public ?string $closedByName = null,
    ) {
    }

    public function isOpen(): bool
    {
        return $this->status === InventoryCountStatus::Offen;
    }

    public function isClosed(): bool
    {
        return $this->status === InventoryCountStatus::Abgeschlossen;
    }

    public function close(DateTimeImmutable $at, ?string $userId, ?string $userName): void
    {
        $this->finish(InventoryCountStatus::Abgeschlossen, $at, $userId, $userName);
    }

    public function cancel(DateTimeImmutable $at, ?string $userId, ?string $userName): void
    {
        $this->finish(InventoryCountStatus::Abgebrochen, $at, $userId, $userName);
    }

    public function assertOpen(): void
    {
        if (!$this->isOpen()) {
            throw new ValidationException(['status' => 'Die Inventur ist bereits ' . mb_strtolower($this->status->label()) . '.']);
        }
    }

    public function assertClosed(): void
    {
        if (!$this->isClosed()) {
            throw new ValidationException(['status' => 'Diese Aktion ist erst nach dem Abschluss der Inventur möglich.']);
        }
    }

    /** Cut-off date for "not seen for X months", relative to the given reference date. */
    public function notSeenCutoff(DateTimeImmutable $reference): DateTimeImmutable
    {
        return $reference->modify('-' . $this->notSeenMonths . ' months');
    }

    private function finish(InventoryCountStatus $status, DateTimeImmutable $at, ?string $userId, ?string $userName): void
    {
        $this->assertOpen();
        $this->status = $status;
        $this->closedAt = $at;
        $this->closedByUserId = $userId;
        $this->closedByName = $userName;
    }
}
