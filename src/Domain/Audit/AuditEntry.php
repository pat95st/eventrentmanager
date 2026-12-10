<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use DateTimeImmutable;

/** A stored audit log row (migration 195). */
final class AuditEntry
{
    /**
     * @param array<string, array{0: mixed, 1: mixed}> $changes field => [old, new]
     * @param array<string, string> $refs referenced id => display name at the time of the change
     * @param array<string, mixed> $context
     */
    public function __construct(
        public readonly int $seq,
        public readonly string $id,
        public readonly DateTimeImmutable $occurredAt,
        public readonly string $entityType,
        public readonly ?string $entityId,
        public readonly ?string $entityLabel,
        public readonly string $action,
        public readonly array $changes,
        public readonly array $refs,
        public readonly array $context,
        public readonly ?string $userId,
        public readonly ?string $userName,
        public readonly ?string $impersonatorUserId,
        public readonly ?string $impersonatorName,
        public readonly string $channel,
        public readonly ?string $channelDetail,
        public readonly string $correlationId,
        public readonly ?string $hash,
        public readonly ?DateTimeImmutable $redactedAt = null,
    ) {
    }

    public function actorLabel(): string
    {
        $name = $this->userName ?? ($this->userId !== null ? $this->userId : AuditChannel::labelFor($this->channel));
        if ($this->impersonatorName !== null || $this->impersonatorUserId !== null) {
            $name .= ' (angemeldet durch ' . ($this->impersonatorName ?? $this->impersonatorUserId) . ')';
        }

        return $name;
    }

    public function channelLabel(): string
    {
        return AuditChannel::labelFor($this->channel) . ($this->channelDetail !== null && $this->channelDetail !== '' ? ' · ' . $this->channelDetail : '');
    }

    /** Value of a change formatted for display: technical value, referenced ids with their name snapshot. */
    public function formatValue(mixed $value): string
    {
        if ($value === null) {
            return '–';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_array($value)) {
            $parts = [];
            foreach ($value as $key => $item) {
                $parts[] = (is_string($key) ? $key . ': ' : '') . $this->formatValue($item);
            }

            return '{' . implode(', ', $parts) . '}';
        }
        $text = (string) $value;
        if (isset($this->refs[$text])) {
            return $text . ' (' . $this->refs[$text] . ')';
        }

        return $text;
    }
}
