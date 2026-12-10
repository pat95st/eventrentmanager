<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditContext;
use App\Application\Audit\AuditDiff;
use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditAction;
use PDO;

/**
 * Audits writes to one table by comparing database rows before and after
 * the write, so the recorded field names are the column names. Used by the
 * Auditing*Repository decorators: the decorator wraps each write method in
 * one of the methods below and leaves reads untouched.
 *
 * Child tables (positions, contacts, ...) are recorded on the parent record
 * with keys like "items[2].quantity" (by position) or "contacts[<id>].email"
 * (by key column).
 */
final class AuditTable
{
    // Internal field holding the key of a child row (removed before recording).
    private const KEY = "\0key";

    /**
     * Shared by all instances, so that children written through another
     * repository (e.g. contacts of a new customer) are recorded as created.
     *
     * @var array<string, array<string, string>> entity type => record id => correlation id of the creating request
     */
    private static array $createdIn = [];

    /**
     * @param string $entityType audit_log.entity_type
     * @param string $table database table
     * @param array<string, string> $references column => AuditReferenceResolverInterface kind
     * @param list<string> $ignore columns that are never recorded
     * @param list<string>|null $only record only these columns (e.g. price-relevant fields)
     * @param list<string> $labelColumns first non-empty column becomes the entity label
     * @param array<string, array{table: string, fk: string|null, order: string, key?: string|null, ignore?: list<string>, only?: list<string>}> $children
     *        prefix => child table; fk null = the whole table; key null = compare by position, else
     *        the key column(s), comma separated
     * @param list<array{0: string, 1: string|null, 2: string}> $transitions [column, new value (null = any non-empty value
     *        that was empty before), action]; the first matching transition decides the action of an update
     * @param string|null $singleton entity id of a single-row settings table (the row is read without id)
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly AuditLogger $audit,
        public readonly string $entityType,
        private readonly string $table,
        private readonly array $references = [],
        private readonly array $ignore = ['created_at', 'updated_at'],
        private readonly ?array $only = null,
        private readonly array $labelColumns = [],
        private readonly array $children = [],
        private readonly array $transitions = [],
        private readonly ?string $singleton = null,
        private readonly string $idColumn = 'id',
        private readonly ?string $createdAction = null,
    ) {
    }

    /**
     * Insert or update of one record.
     *
     * @template T
     * @param callable(): T $write
     * @return T
     */
    public function save(string $id, callable $write): mixed
    {
        $before = $this->row($id);
        $result = $write();
        $after = $this->row($id);
        if ($before === null && $after !== null) {
            self::$createdIn[$this->entityType][$id] = AuditContext::correlationId();
        }
        $this->recordRow($id, $before, $after);

        return $result;
    }

    /**
     * Single-row settings table.
     *
     * @template T
     * @param callable(): T $write
     * @return T
     */
    public function saveSingleton(callable $write): mixed
    {
        return $this->save((string) $this->singleton, $write);
    }

    /**
     * Deletion of one record together with its children.
     *
     * @template T
     * @param callable(): T $write
     * @return T
     */
    public function delete(string $id, callable $write): mixed
    {
        $before = $this->row($id);
        $children = [];
        foreach (array_keys($this->children) as $prefix) {
            $children[$prefix] = $this->childRows($prefix, $id);
        }
        $result = $write();
        if ($before === null || $this->row($id) !== null) {
            return $result;
        }
        $changes = AuditDiff::fields($this->filter($before, [...$this->ignore, $this->idColumn], $this->only), null);
        foreach ($children as $prefix => $rows) {
            $changes += $this->diffChildren($prefix, $rows, []);
        }
        $this->audit->record($this->entityType, $id, $this->label($before), AuditAction::DELETED, $changes, [], $this->references);

        return $result;
    }

    /**
     * Replacement of (some of) the children of one parent record.
     *
     * @template T
     * @param callable(): T $write
     * @return T
     */
    public function saveChildren(string $prefix, string $parentId, callable $write): mixed
    {
        $before = $this->childRows($prefix, $parentId);
        $result = $write();
        $changes = $this->diffChildren($prefix, $before, $this->childRows($prefix, $parentId));
        if ($changes !== []) {
            $parentRow = $this->singleton !== null ? null : $this->row($parentId);
            $action = (self::$createdIn[$this->entityType][$parentId] ?? null) === AuditContext::correlationId() ? AuditAction::CREATED : AuditAction::UPDATED;
            $this->audit->record($this->entityType, $parentId, $parentRow !== null ? $this->label($parentRow) : null, $action, $changes, [], $this->references);
        }

        return $result;
    }

    /**
     * Write to a single child row identified by its own id (e.g. delete of
     * one position): the parent is looked up before the write.
     *
     * @template T
     * @param callable(): T $write
     * @return T
     */
    public function saveChild(string $prefix, string $childId, callable $write): mixed
    {
        $child = $this->children[$prefix];
        $stmt = $this->pdo->prepare(sprintf('SELECT %s FROM %s WHERE id = :id', $child['fk'], $child['table']));
        $stmt->execute(['id' => $childId]);
        $parentId = $stmt->fetchColumn();
        if ($parentId === false || $parentId === null) {
            return $write();
        }

        return $this->saveChildren($prefix, (string) $parentId, $write);
    }

    /**
     * Write that can touch several rows of the table (e.g. "mark as default",
     * which also resets the previous default). One entry per changed row.
     *
     * @template T
     * @param callable(): T $write
     * @return T
     */
    public function saveAll(callable $write, ?string $whereColumn = null, ?string $whereValue = null): mixed
    {
        $before = $this->rowsById($whereColumn, $whereValue);
        $result = $write();
        $after = $this->rowsById($whereColumn, $whereValue);
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $id) {
            $this->recordRow((string) $id, $before[$id] ?? null, $after[$id] ?? null);
        }

        return $result;
    }

    /** @return array<string, mixed>|null */
    public function row(string $id): ?array
    {
        if ($this->singleton !== null) {
            $stmt = $this->pdo->query(sprintf('SELECT * FROM %s LIMIT 1', $this->table));
        } else {
            $stmt = $this->pdo->prepare(sprintf('SELECT * FROM %s WHERE %s = :id', $this->table, $this->idColumn));
            $stmt->execute(['id' => $id]);
        }
        $row = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    private function recordRow(string $id, ?array $before, ?array $after): void
    {
        if ($before === null && $after === null) {
            return;
        }
        $ignore = [...$this->ignore, $this->idColumn];
        $old = $before !== null ? $this->filter($before, $ignore, $this->only) : null;
        $new = $after !== null ? $this->filter($after, $ignore, $this->only) : null;
        $action = match (true) {
            $before === null => $this->createdAction ?? AuditAction::CREATED,
            $after === null => AuditAction::DELETED,
            default => $this->transition($before, $after),
        };
        $this->audit->recordDiff(
            $this->entityType,
            $id,
            $this->label($after ?? $before),
            $old,
            $new,
            $action,
            $this->references,
            [],
            [],
        );
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    private function transition(array $before, array $after): string
    {
        foreach ($this->transitions as [$column, $value, $action]) {
            $old = $before[$column] ?? null;
            $new = $after[$column] ?? null;
            if ($value === null ? (($old === null || $old === '') && $new !== null && $new !== '') : ($old !== $value && $new === $value)) {
                return $action;
            }
        }

        return AuditAction::UPDATED;
    }

    /** @return list<array<string, mixed>> */
    private function childRows(string $prefix, ?string $parentId): array
    {
        $child = $this->children[$prefix];
        if ($child['fk'] === null) {
            $stmt = $this->pdo->query(sprintf('SELECT * FROM %s ORDER BY %s', $child['table'], $child['order']));
        } else {
            $stmt = $this->pdo->prepare(sprintf('SELECT * FROM %s WHERE %s = :parent ORDER BY %s', $child['table'], $child['fk'], $child['order']));
            $stmt->execute(['parent' => $parentId]);
        }
        $rows = [];
        foreach ($stmt !== false ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
            // the id of a child row is its key or meaningless (positions are compared by position)
            $ignore = array_merge($child['ignore'] ?? [], ['id'], $child['fk'] !== null ? [$child['fk']] : []);
            $filtered = $this->filter($row, $ignore, $child['only'] ?? null);
            if (($child['key'] ?? null) !== null) {
                $keyValues = array_map(static fn (string $column) => (string) $row[$column], explode(',', $child['key']));
                $filtered = [self::KEY => implode('/', $keyValues)] + $filtered;
            }
            $rows[] = $filtered;
        }

        return $rows;
    }

    /**
     * @param list<array<string, mixed>> $before
     * @param list<array<string, mixed>> $after
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    private function diffChildren(string $prefix, array $before, array $after): array
    {
        if (($this->children[$prefix]['key'] ?? null) === null) {
            return AuditDiff::rows($prefix, $before, $after);
        }
        $byKey = static function (array $rows): array {
            $indexed = [];
            foreach ($rows as $row) {
                $id = (string) $row[self::KEY];
                unset($row[self::KEY]);
                $indexed[$id] = $row;
            }

            return $indexed;
        };
        $old = $byKey($before);
        $new = $byKey($after);
        $changes = [];
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $id) {
            $name = $prefix . '[' . $id . ']';
            if (!isset($old[$id]) || !isset($new[$id])) {
                $changes[$name] = [$old[$id] ?? null, $new[$id] ?? null];

                continue;
            }
            foreach (AuditDiff::fields($old[$id], $new[$id]) as $field => $pair) {
                $changes[$name . '.' . $field] = $pair;
            }
        }

        return $changes;
    }

    /** @return array<string, array<string, mixed>> id => row */
    private function rowsById(?string $whereColumn, ?string $whereValue): array
    {
        if ($whereColumn === null) {
            $stmt = $this->pdo->query(sprintf('SELECT * FROM %s', $this->table));
        } else {
            $stmt = $this->pdo->prepare(sprintf('SELECT * FROM %s WHERE %s = :value', $this->table, $whereColumn));
            $stmt->execute(['value' => $whereValue]);
        }
        $rows = [];
        foreach ($stmt !== false ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
            $rows[(string) $row[$this->idColumn]] = $row;
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $ignore
     * @param list<string>|null $only
     * @return array<string, mixed>
     */
    private function filter(array $row, array $ignore, ?array $only): array
    {
        if ($only !== null) {
            $row = array_intersect_key($row, array_flip($only));
        }

        return array_diff_key($row, array_flip($ignore));
    }

    /** @param array<string, mixed> $row */
    private function label(array $row): ?string
    {
        foreach ($this->labelColumns as $column) {
            $value = $row[$column] ?? null;
            if ($value !== null && $value !== '') {
                return (string) $value;
            }
        }

        return null;
    }
}
