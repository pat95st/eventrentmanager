<?php

declare(strict_types=1);

namespace App\Application\Audit\Query;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Audit\AuditEntry;
use DateTimeImmutable;

/**
 * Consecutive audit log entries of one request/job (same correlation id),
 * shown as one block in the history and as one expandable row in the
 * global list ("CSV-Import: 340 Artikel geändert", decision F16).
 */
final class AuditGroup
{
    /** @param list<AuditEntry> $entries in display order */
    public function __construct(public readonly array $entries)
    {
    }

    /**
     * @param list<AuditEntry> $entries
     * @return list<AuditGroup>
     */
    public static function consecutive(array $entries): array
    {
        $groups = [];
        $current = [];
        foreach ($entries as $entry) {
            if ($current !== [] && $current[0]->correlationId !== $entry->correlationId) {
                $groups[] = new self($current);
                $current = [];
            }
            $current[] = $entry;
        }
        if ($current !== []) {
            $groups[] = new self($current);
        }

        return $groups;
    }

    public function first(): AuditEntry
    {
        return $this->entries[0];
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->first()->occurredAt;
    }

    public function isHighlighted(): bool
    {
        foreach ($this->entries as $entry) {
            if (AuditAction::isHighlighted($entry->action)) {
                return true;
            }
        }

        return false;
    }

    /** Most significant action of the group (a milestone wins over "geändert"). */
    public function mainAction(): string
    {
        foreach ($this->entries as $entry) {
            if (AuditAction::isHighlighted($entry->action)) {
                return $entry->action;
            }
        }
        foreach ($this->entries as $entry) {
            if ($entry->action !== AuditAction::UPDATED) {
                return $entry->action;
            }
        }

        return $this->first()->action;
    }

    /** Number of distinct records touched by the group. */
    public function recordCount(): int
    {
        $keys = [];
        foreach ($this->entries as $entry) {
            $keys[$entry->entityType . '|' . $entry->entityId] = true;
        }

        return count($keys);
    }

    /** e.g. "3 Rechnungen: geändert" for a batch, otherwise the single record. */
    public function summary(): string
    {
        $types = [];
        $actions = [];
        foreach ($this->entries as $entry) {
            $types[AuditEntityType::label($entry->entityType)] = true;
            $actions[AuditAction::label($entry->action)] = true;
        }

        return $this->recordCount() . ' × ' . implode(', ', array_keys($types)) . ': ' . implode(', ', array_keys($actions));
    }
}
