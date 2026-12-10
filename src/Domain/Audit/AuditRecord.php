<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use DateTimeImmutable;

/** A not yet stored audit log row; the repository adds seq and the hashes when appending it. */
final class AuditRecord
{
    /**
     * @param array<string, array{0: mixed, 1: mixed}> $changes field => [old, new]
     * @param array<string, string> $refs referenced id => display name at the time of the change
     * @param array<string, mixed> $context event details
     */
    public function __construct(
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
    ) {
    }

    /**
     * Raw column values as stored. The JSON strings are produced once here,
     * the hash is computed over exactly these strings.
     *
     * @return array<string, string|null>
     */
    public function toRow(): array
    {
        return [
            'id' => $this->id,
            'occurred_at' => $this->occurredAt->format('Y-m-d H:i:s'),
            'entity_type' => $this->entityType,
            'entity_id' => $this->entityId,
            'entity_label' => self::truncate($this->entityLabel, 255),
            'action' => $this->action,
            'changes' => self::json($this->changes) ?? '{}',
            'refs' => self::json($this->refs),
            'context' => self::json($this->context),
            'user_id' => $this->userId,
            'user_name' => self::truncate($this->userName, 150),
            'impersonator_user_id' => $this->impersonatorUserId,
            'impersonator_name' => self::truncate($this->impersonatorName, 150),
            'channel' => $this->channel,
            'channel_detail' => self::truncate($this->channelDetail, 150),
            'correlation_id' => $this->correlationId,
        ];
    }

    /** @param array<mixed> $data */
    private static function json(array $data): ?string
    {
        if ($data === []) {
            return null;
        }

        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    private static function truncate(?string $value, int $length): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $length);
    }
}
