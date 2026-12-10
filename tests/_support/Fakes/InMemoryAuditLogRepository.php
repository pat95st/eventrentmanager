<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditCheckResult;
use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditFilter;
use App\Domain\Audit\AuditHash;
use App\Domain\Audit\AuditLogRepositoryInterface;
use App\Domain\Audit\AuditRecord;
use App\Domain\Audit\AuditRedaction;
use DateTimeImmutable;

/**
 * In-memory audit log with the same hash chain as MariadbAuditLogRepository:
 * rows are kept as raw column arrays so tests can tamper with them.
 */
final class InMemoryAuditLogRepository implements AuditLogRepositoryInterface
{
    /** @var array<int, array<string, mixed>> seq => raw row */
    public array $rows = [];
    public array $head = ['lastSeq' => 0, 'lastHash' => AuditHash::GENESIS];
    /** @var AuditCheckResult[] */
    public array $checks = [];
    private int $nextSeq = 1;

    public function append(AuditRecord $record): void
    {
        $this->sealPending();
        $row = $record->toRow();
        $payloadHash = AuditHash::payload((string) $row['changes'], $row['refs'], $row['context']);
        $hash = AuditHash::row($this->head['lastHash'], $row, $payloadHash);
        $seq = $this->nextSeq++;
        $this->rows[$seq] = ['seq' => $seq] + $row + ['prev_hash' => $this->head['lastHash'], 'payload_hash' => $payloadHash, 'hash' => $hash, 'redacted_at' => null];
        $this->head = ['lastSeq' => $seq, 'lastHash' => $hash];
    }

    /** Adds a row without hash, like migration 195 does for the logbook changes. */
    public function addPending(AuditRecord $record): void
    {
        $seq = $this->nextSeq++;
        $this->rows[$seq] = ['seq' => $seq] + $record->toRow() + ['prev_hash' => null, 'payload_hash' => null, 'hash' => null, 'redacted_at' => null];
    }

    public function search(AuditFilter $filter, int $limit, int $offset): array
    {
        return array_slice(array_reverse($this->matching($filter)), $offset, $limit);
    }

    public function count(AuditFilter $filter): int
    {
        return count($this->matching($filter));
    }

    public function each(AuditFilter $filter, callable $callback): void
    {
        foreach ($this->matching($filter) as $entry) {
            $callback($entry);
        }
    }

    public function findByEntity(string $entityType, string $entityId): array
    {
        return $this->matching(new AuditFilter(entityType: $entityType, entityId: $entityId));
    }

    public function sealPending(): int
    {
        $sealed = 0;
        ksort($this->rows);
        foreach ($this->rows as $seq => $row) {
            if ($row['hash'] !== null) {
                continue;
            }
            $payloadHash = AuditHash::payload((string) $row['changes'], $row['refs'], $row['context']);
            $hash = AuditHash::row($this->head['lastHash'], $row, $payloadHash);
            $this->rows[$seq] = ['prev_hash' => $this->head['lastHash'], 'payload_hash' => $payloadHash, 'hash' => $hash] + $row;
            $this->head = ['lastSeq' => $seq, 'lastHash' => $hash];
            $sealed++;
        }

        return $sealed;
    }

    public function eachRaw(callable $callback): void
    {
        ksort($this->rows);
        foreach ($this->rows as $row) {
            $callback($row);
        }
    }

    public function head(): array
    {
        return $this->head;
    }

    public function latestPurgeAnchor(): ?array
    {
        foreach (array_reverse($this->rows) as $row) {
            if ($row['entity_type'] === 'audit_log' && $row['action'] === AuditAction::PURGED) {
                return json_decode((string) $row['context'], true);
            }
        }

        return null;
    }

    public function purgeBefore(DateTimeImmutable $cutoff, AuditRecord $anchor): int
    {
        $this->sealPending();
        ksort($this->rows);
        $purgeUpTo = 0;
        foreach ($this->rows as $seq => $row) {
            if ($row['occurred_at'] >= $cutoff->format('Y-m-d H:i:s')) {
                break;
            }
            $purgeUpTo = $seq;
        }
        if ($purgeUpTo === 0) {
            return 0;
        }
        $last = $this->rows[$purgeUpTo];
        $count = count(array_filter(array_keys($this->rows), static fn (int $s) => $s <= $purgeUpTo));
        $this->append(new AuditRecord(
            $anchor->id, $anchor->occurredAt, $anchor->entityType, $anchor->entityId, $anchor->entityLabel, $anchor->action, $anchor->changes, $anchor->refs,
            $anchor->context + ['cutoff' => $cutoff->format('Y-m-d H:i:s'), 'last_purged_seq' => $purgeUpTo, 'last_purged_hash' => $last['hash'], 'deleted_entries' => $count],
            $anchor->userId, $anchor->userName, $anchor->impersonatorUserId, $anchor->impersonatorName, $anchor->channel, $anchor->channelDetail, $anchor->correlationId,
        ));
        foreach (array_keys($this->rows) as $seq) {
            if ($seq <= $purgeUpTo) {
                unset($this->rows[$seq]);
            }
        }

        return $count;
    }

    public function redact(string $entityType, string $entityId, array $referencedIds): array
    {
        $this->sealPending();
        $redacted = [];
        foreach ($this->rows as $seq => $row) {
            $own = $row['entity_type'] === $entityType && $row['entity_id'] === $entityId;
            $refs = $row['refs'] !== null ? (array) json_decode((string) $row['refs'], true) : [];
            $newRefs = AuditRedaction::refs($refs, $referencedIds);
            if (!$own && $newRefs === $refs) {
                continue;
            }
            $json = static fn (array $data): string => (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
            $this->rows[$seq]['changes'] = $json($own ? AuditRedaction::all((array) json_decode((string) $row['changes'], true)) : (array) json_decode((string) $row['changes'], true));
            $this->rows[$seq]['refs'] = $row['refs'] !== null ? $json($own ? AuditRedaction::all($refs) : $newRefs) : null;
            if ($own && $row['context'] !== null) {
                $this->rows[$seq]['context'] = $json(AuditRedaction::all((array) json_decode((string) $row['context'], true)));
            }
            $this->rows[$seq]['redacted_at'] = '2026-01-01 00:00:00';
            $redacted[] = $seq;
        }

        return $redacted;
    }

    public function saveCheck(AuditCheckResult $result): void
    {
        $this->checks[] = $result;
    }

    public function latestCheck(): ?AuditCheckResult
    {
        return $this->checks === [] ? null : $this->checks[count($this->checks) - 1];
    }

    public function actors(): array
    {
        $actors = [];
        foreach ($this->rows as $row) {
            if ($row['user_id'] !== null) {
                $actors[$row['user_id']] = ['id' => $row['user_id'], 'name' => (string) ($row['user_name'] ?? $row['user_id'])];
            }
        }

        return array_values($actors);
    }

    /** @return list<AuditEntry> oldest first */
    public function entries(): array
    {
        return $this->matching(new AuditFilter());
    }

    /** @return list<AuditEntry> oldest first */
    private function matching(AuditFilter $filter): array
    {
        ksort($this->rows);
        $entries = [];
        foreach ($this->rows as $row) {
            if (($filter->entityType !== null && $row['entity_type'] !== $filter->entityType)
                || ($filter->entityId !== null && $row['entity_id'] !== $filter->entityId)
                || ($filter->action !== null && $row['action'] !== $filter->action)
                || ($filter->userId !== null && $row['user_id'] !== $filter->userId && $row['impersonator_user_id'] !== $filter->userId)
                || ($filter->correlationId !== null && $row['correlation_id'] !== $filter->correlationId)) {
                continue;
            }
            $entries[] = new AuditEntry(
                (int) $row['seq'], (string) $row['id'], new DateTimeImmutable((string) $row['occurred_at']), (string) $row['entity_type'],
                $row['entity_id'], $row['entity_label'], (string) $row['action'],
                (array) json_decode((string) $row['changes'], true), $row['refs'] !== null ? (array) json_decode((string) $row['refs'], true) : [],
                $row['context'] !== null ? (array) json_decode((string) $row['context'], true) : [],
                $row['user_id'], $row['user_name'], $row['impersonator_user_id'], $row['impersonator_name'],
                (string) $row['channel'], $row['channel_detail'], (string) $row['correlation_id'], $row['hash'],
            );
        }

        return $entries;
    }
}
