<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditCheckResult;
use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditFilter;
use App\Domain\Audit\AuditHash;
use App\Domain\Audit\AuditLogRepositoryInterface;
use App\Domain\Audit\AuditRecord;
use App\Domain\Audit\AuditRedaction;
use DateTimeImmutable;
use PDO;

/**
 * audit_log with hash chain (migration 195). Appending locks the singleton
 * audit_log_head (SELECT ... FOR UPDATE), so concurrent requests extend the
 * chain one after another. Within an open transaction of the caller the row
 * is part of that transaction; otherwise a short own transaction is used.
 */
final class MariadbAuditLogRepository implements AuditLogRepositoryInterface
{
    private const HASHED_COLUMNS = [
        'id', 'occurred_at', 'entity_type', 'entity_id', 'entity_label', 'action', 'changes', 'refs', 'context',
        'user_id', 'user_name', 'impersonator_user_id', 'impersonator_name', 'channel', 'channel_detail', 'correlation_id',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function append(AuditRecord $record): void
    {
        $this->inTransaction(function () use ($record): void {
            [, $prevHash] = $this->lockHead();
            $prevHash = $this->sealPendingLocked($prevHash);

            $row = $record->toRow();
            $payloadHash = AuditHash::payload((string) $row['changes'], $row['refs'], $row['context']);
            $hash = AuditHash::row($prevHash, $row, $payloadHash);

            $columns = self::HASHED_COLUMNS;
            $this->pdo->prepare(
                'INSERT INTO audit_log (' . implode(', ', $columns) . ', prev_hash, payload_hash, hash)
                 VALUES (:' . implode(', :', $columns) . ', :prev_hash, :payload_hash, :hash)'
            )->execute($row + ['prev_hash' => $prevHash, 'payload_hash' => $payloadHash, 'hash' => $hash]);

            $this->updateHead((int) $this->pdo->lastInsertId(), $hash);
        });
    }

    public function search(AuditFilter $filter, int $limit, int $offset): array
    {
        [$where, $params] = $this->where($filter);
        $stmt = $this->pdo->prepare('SELECT * FROM audit_log' . $where . ' ORDER BY seq DESC LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset));
        $stmt->execute($params);

        return array_map($this->hydrate(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function count(AuditFilter $filter): int
    {
        [$where, $params] = $this->where($filter);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM audit_log' . $where);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public function each(AuditFilter $filter, callable $callback): void
    {
        [$where, $params] = $this->where($filter);
        $lastSeq = 0;
        do {
            $stmt = $this->pdo->prepare('SELECT * FROM audit_log' . ($where === '' ? ' WHERE ' : $where . ' AND ') . 'seq > :after_seq ORDER BY seq ASC LIMIT 500');
            $stmt->execute($params + ['after_seq' => $lastSeq]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $lastSeq = (int) $row['seq'];
                $callback($this->hydrate($row));
            }
        } while (count($rows) === 500);
    }

    public function findByEntity(string $entityType, string $entityId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM audit_log WHERE entity_type = :type AND entity_id = :id ORDER BY seq ASC');
        $stmt->execute(['type' => $entityType, 'id' => $entityId]);

        return array_map($this->hydrate(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function sealPending(): int
    {
        $sealed = 0;
        $this->inTransaction(function () use (&$sealed): void {
            [, $prevHash] = $this->lockHead();
            $this->sealPendingLocked($prevHash, $sealed);
        });

        return $sealed;
    }

    public function eachRaw(callable $callback): void
    {
        $lastSeq = 0;
        do {
            $stmt = $this->pdo->prepare('SELECT * FROM audit_log WHERE seq > :after ORDER BY seq ASC LIMIT 1000');
            $stmt->execute(['after' => $lastSeq]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $lastSeq = (int) $row['seq'];
                $callback($row);
            }
        } while (count($rows) === 1000);
    }

    public function head(): array
    {
        $row = $this->pdo->query('SELECT last_seq, last_hash FROM audit_log_head WHERE id = 1')->fetch(PDO::FETCH_ASSOC);

        return ['lastSeq' => (int) ($row['last_seq'] ?? 0), 'lastHash' => (string) ($row['last_hash'] ?? AuditHash::GENESIS)];
    }

    public function latestPurgeAnchor(): ?array
    {
        $stmt = $this->pdo->prepare('SELECT context FROM audit_log WHERE entity_type = :type AND action = :action ORDER BY seq DESC LIMIT 1');
        $stmt->execute(['type' => 'audit_log', 'action' => AuditAction::PURGED]);
        $context = $stmt->fetchColumn();
        if ($context === false || $context === null) {
            return null;
        }
        $data = json_decode((string) $context, true);

        return is_array($data) ? $data : null;
    }

    public function purgeBefore(DateTimeImmutable $cutoff, AuditRecord $anchor): int
    {
        $deleted = 0;
        $this->inTransaction(function () use ($cutoff, $anchor, &$deleted): void {
            [, $prevHash] = $this->lockHead();
            $this->sealPendingLocked($prevHash);
            // Everything up to the newest row older than the cutoff that has
            // no younger row before it in chain order.
            $stmt = $this->pdo->prepare('SELECT MIN(seq) FROM audit_log WHERE occurred_at >= :cutoff');
            $stmt->execute(['cutoff' => $cutoff->format('Y-m-d H:i:s')]);
            $firstKept = $stmt->fetchColumn();
            $maxStmt = $this->pdo->query('SELECT MAX(seq) FROM audit_log');
            $lastSeq = $maxStmt !== false ? $maxStmt->fetchColumn() : null;
            if ($lastSeq === null || $lastSeq === false) {
                return;
            }
            $purgeUpTo = $firstKept === null || $firstKept === false ? (int) $lastSeq : (int) $firstKept - 1;
            if ($purgeUpTo < 1) {
                return;
            }
            $hashStmt = $this->pdo->prepare('SELECT seq, hash FROM audit_log WHERE seq <= :seq ORDER BY seq DESC LIMIT 1');
            $hashStmt->execute(['seq' => $purgeUpTo]);
            $last = $hashStmt->fetch(PDO::FETCH_ASSOC);
            if ($last === false) {
                return;
            }
            $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM audit_log WHERE seq <= :seq');
            $countStmt->execute(['seq' => $purgeUpTo]);
            $count = (int) $countStmt->fetchColumn();
            if ($count === 0) {
                return;
            }

            // The anchor is appended first, so the purge itself is part of the chain.
            $this->append(new AuditRecord(
                $anchor->id,
                $anchor->occurredAt,
                $anchor->entityType,
                $anchor->entityId,
                $anchor->entityLabel,
                $anchor->action,
                $anchor->changes,
                $anchor->refs,
                $anchor->context + [
                    'cutoff' => $cutoff->format('Y-m-d H:i:s'),
                    'last_purged_seq' => (int) $last['seq'],
                    'last_purged_hash' => (string) $last['hash'],
                    'deleted_entries' => $count,
                ],
                $anchor->userId,
                $anchor->userName,
                $anchor->impersonatorUserId,
                $anchor->impersonatorName,
                $anchor->channel,
                $anchor->channelDetail,
                $anchor->correlationId,
            ));
            $this->pdo->prepare('DELETE FROM audit_log WHERE seq <= :seq')->execute(['seq' => $purgeUpTo]);
            $deleted = $count;
        });

        return $deleted;
    }

    public function redact(string $entityType, string $entityId, array $referencedIds): array
    {
        $redacted = [];
        $this->inTransaction(function () use ($entityType, $entityId, $referencedIds, &$redacted): void {
            [, $prevHash] = $this->lockHead();
            $this->sealPendingLocked($prevHash);
            $conditions = ['(entity_type = :type AND entity_id = :id)'];
            $params = ['type' => $entityType, 'id' => $entityId];
            foreach (array_values($referencedIds) as $i => $refId) {
                $conditions[] = 'refs LIKE :ref' . $i;
                $params['ref' . $i] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], json_encode($refId)) . '%';
            }
            $select = $this->pdo->prepare('SELECT seq, entity_type, entity_id, changes, refs, context FROM audit_log WHERE ' . implode(' OR ', $conditions) . ' ORDER BY seq');
            $select->execute($params);
            $update = $this->pdo->prepare('UPDATE audit_log SET changes = :changes, refs = :refs, context = :context, redacted_at = :now WHERE seq = :seq');
            $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
            foreach ($select->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $own = $row['entity_type'] === $entityType && $row['entity_id'] === $entityId;
                $refs = $row['refs'] !== null ? (array) json_decode((string) $row['refs'], true) : [];
                $newRefs = AuditRedaction::refs($refs, $referencedIds);
                if (!$own && $newRefs === $refs) {
                    continue; // LIKE matched something else than a reference key
                }
                $changes = (array) json_decode((string) $row['changes'], true);
                $context = $row['context'] !== null ? (array) json_decode((string) $row['context'], true) : null;
                $update->execute([
                    'changes' => self::json($own ? AuditRedaction::all($changes) : $changes),
                    'refs' => $row['refs'] !== null ? self::json($own ? AuditRedaction::all($refs) : $newRefs) : null,
                    'context' => $context !== null ? self::json($own ? AuditRedaction::all($context) : $context) : null,
                    'now' => $now,
                    'seq' => $row['seq'],
                ]);
                $redacted[] = (int) $row['seq'];
            }
        });

        return $redacted;
    }

    /** @param array<mixed> $data */
    private static function json(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    public function saveCheck(AuditCheckResult $result): void
    {
        $this->pdo->prepare(
            'INSERT INTO audit_log_checks (id, checked_at, ok, checked_entries, broken_seq, message, trigger_source)
             VALUES (:id, :checked_at, :ok, :checked_entries, :broken_seq, :message, :trigger_source)'
        )->execute([
            'id' => $result->id,
            'checked_at' => $result->checkedAt->format('Y-m-d H:i:s'),
            'ok' => $result->ok ? 1 : 0,
            'checked_entries' => $result->checkedEntries,
            'broken_seq' => $result->brokenSeq,
            'message' => mb_substr($result->message, 0, 1000),
            'trigger_source' => $result->triggerSource,
        ]);
    }

    public function latestCheck(): ?AuditCheckResult
    {
        $stmt = $this->pdo->query('SELECT * FROM audit_log_checks ORDER BY checked_at DESC, id DESC LIMIT 1');
        $row = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        if ($row === false) {
            return null;
        }

        return new AuditCheckResult(
            (string) $row['id'],
            new DateTimeImmutable((string) $row['checked_at']),
            (bool) $row['ok'],
            (int) $row['checked_entries'],
            $row['broken_seq'] !== null ? (int) $row['broken_seq'] : null,
            (string) $row['message'],
            (string) $row['trigger_source'],
        );
    }

    public function actors(): array
    {
        $stmt = $this->pdo->query(
            'SELECT user_id, MAX(user_name) AS name FROM audit_log WHERE user_id IS NOT NULL GROUP BY user_id ORDER BY name'
        );
        $actors = [];
        foreach ($stmt !== false ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
            $actors[] = ['id' => (string) $row['user_id'], 'name' => (string) ($row['name'] ?? $row['user_id'])];
        }

        return $actors;
    }

    /** @return array{0: int, 1: string} last_seq, last_hash of the locked head */
    private function lockHead(): array
    {
        $row = $this->pdo->query('SELECT last_seq, last_hash FROM audit_log_head WHERE id = 1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            $this->pdo->exec("INSERT INTO audit_log_head (id, last_seq, last_hash) VALUES (1, 0, '" . AuditHash::GENESIS . "')");

            return [0, AuditHash::GENESIS];
        }

        return [(int) $row['last_seq'], (string) $row['last_hash']];
    }

    private function updateHead(int $seq, string $hash): void
    {
        $this->pdo->prepare('UPDATE audit_log_head SET last_seq = :seq, last_hash = :hash WHERE id = 1')
            ->execute(['seq' => $seq, 'hash' => $hash]);
    }

    /**
     * Seals rows without hash (taken over by a migration) in seq order;
     * the head must be locked. Returns the hash of the newest row.
     */
    private function sealPendingLocked(string $prevHash, int &$sealed = 0): string
    {
        $stmt = $this->pdo->query('SELECT * FROM audit_log WHERE hash IS NULL ORDER BY seq ASC');
        $rows = $stmt !== false ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        if ($rows === []) {
            return $prevHash;
        }
        $update = $this->pdo->prepare('UPDATE audit_log SET prev_hash = :prev_hash, payload_hash = :payload_hash, hash = :hash WHERE seq = :seq AND hash IS NULL');
        $seq = 0;
        foreach ($rows as $row) {
            $payloadHash = AuditHash::payload((string) $row['changes'], $row['refs'], $row['context']);
            $hash = AuditHash::row($prevHash, $row, $payloadHash);
            $update->execute(['prev_hash' => $prevHash, 'payload_hash' => $payloadHash, 'hash' => $hash, 'seq' => $row['seq']]);
            $prevHash = $hash;
            $seq = (int) $row['seq'];
            $sealed++;
        }
        $this->updateHead($seq, $prevHash);

        return $prevHash;
    }

    private function inTransaction(callable $work): void
    {
        if ($this->pdo->inTransaction()) {
            $work();

            return;
        }
        $this->pdo->beginTransaction();
        try {
            $work();
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function where(AuditFilter $filter): array
    {
        $conditions = [];
        $params = [];
        if ($filter->from !== null) {
            $conditions[] = 'occurred_at >= :from';
            $params['from'] = $filter->from->format('Y-m-d 00:00:00');
        }
        if ($filter->to !== null) {
            $conditions[] = 'occurred_at <= :to';
            $params['to'] = $filter->to->format('Y-m-d 23:59:59');
        }
        if ($filter->userId !== null) {
            $conditions[] = '(user_id = :user OR impersonator_user_id = :user2)';
            $params['user'] = $filter->userId;
            $params['user2'] = $filter->userId;
        }
        if ($filter->entityType !== null) {
            $conditions[] = 'entity_type = :entity_type';
            $params['entity_type'] = $filter->entityType;
        }
        if ($filter->entityId !== null) {
            $conditions[] = 'entity_id = :entity_id';
            $params['entity_id'] = $filter->entityId;
        }
        if ($filter->action !== null) {
            $conditions[] = 'action = :action';
            $params['action'] = $filter->action;
        }
        if ($filter->correlationId !== null) {
            $conditions[] = 'correlation_id = :correlation_id';
            $params['correlation_id'] = $filter->correlationId;
        }

        return [$conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions), $params];
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): AuditEntry
    {
        $decode = static function (mixed $json): array {
            if ($json === null || $json === '') {
                return [];
            }
            $data = json_decode((string) $json, true);

            return is_array($data) ? $data : [];
        };

        return new AuditEntry(
            seq: (int) $row['seq'],
            id: (string) $row['id'],
            occurredAt: new DateTimeImmutable((string) $row['occurred_at']),
            entityType: (string) $row['entity_type'],
            entityId: $row['entity_id'] !== null ? (string) $row['entity_id'] : null,
            entityLabel: $row['entity_label'] !== null ? (string) $row['entity_label'] : null,
            action: (string) $row['action'],
            changes: $decode($row['changes']),
            refs: $decode($row['refs']),
            context: $decode($row['context']),
            userId: $row['user_id'] !== null ? (string) $row['user_id'] : null,
            userName: $row['user_name'] !== null ? (string) $row['user_name'] : null,
            impersonatorUserId: $row['impersonator_user_id'] !== null ? (string) $row['impersonator_user_id'] : null,
            impersonatorName: $row['impersonator_name'] !== null ? (string) $row['impersonator_name'] : null,
            channel: (string) $row['channel'],
            channelDetail: $row['channel_detail'] !== null ? (string) $row['channel_detail'] : null,
            correlationId: (string) $row['correlation_id'],
            hash: $row['hash'] !== null ? (string) $row['hash'] : null,
            redactedAt: $row['redacted_at'] !== null ? new DateTimeImmutable((string) $row['redacted_at']) : null,
        );
    }
}
