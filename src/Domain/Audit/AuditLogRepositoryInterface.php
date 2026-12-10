<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use DateTimeImmutable;

/**
 * Append-only storage of the audit log (migration 195). There is no method
 * to change or delete single entries; the only deletion is the purge after
 * the retention period, which writes an anchor row first.
 */
interface AuditLogRepositoryInterface
{
    /**
     * Appends a row to the hash chain. Takes part in an open transaction of
     * the caller (a rollback then also removes the row), otherwise uses its
     * own. Seals pending rows (taken over by a migration) first.
     */
    public function append(AuditRecord $record): void;

    /** @return AuditEntry[] newest first */
    public function search(AuditFilter $filter, int $limit, int $offset): array;

    public function count(AuditFilter $filter): int;

    /**
     * Calls $callback for every matching entry, oldest first, without loading all of them at once (export).
     *
     * @param callable(AuditEntry): void $callback
     */
    public function each(AuditFilter $filter, callable $callback): void;

    /** @return AuditEntry[] oldest first */
    public function findByEntity(string $entityType, string $entityId): array;

    /** Computes the hashes of rows without hash (seq order); returns how many were sealed. */
    public function sealPending(): int;

    /**
     * Raw rows for the chain verification, oldest first.
     *
     * @param callable(array<string, mixed>): void $callback
     */
    public function eachRaw(callable $callback): void;

    /** @return array{lastSeq: int, lastHash: string} */
    public function head(): array;

    /** Context of the newest purge anchor (keys last_purged_seq, last_purged_hash) or null. */
    public function latestPurgeAnchor(): ?array;

    /**
     * Deletes all rows that occurred before $cutoff (and every older row in
     * chain order) after appending $anchor, whose context the repository
     * completes with last_purged_seq/last_purged_hash/deleted_entries.
     * Returns the number of deleted rows (0 = nothing to purge, no anchor written).
     */
    public function purgeBefore(DateTimeImmutable $cutoff, AuditRecord $anchor): int;

    /**
     * Blacks out the stored values of all entries of one record and the
     * names of the given ids wherever other entries refer to them (see
     * AuditRedaction). Sets redacted_at; the hashes stay unchanged. Returns
     * the seq of every redacted row.
     *
     * @param list<string> $referencedIds
     * @return list<int>
     */
    public function redact(string $entityType, string $entityId, array $referencedIds): array;

    public function saveCheck(AuditCheckResult $result): void;

    public function latestCheck(): ?AuditCheckResult;

    /** @return list<array{id: string, name: string}> users that appear as actor, for the filter */
    public function actors(): array;
}
