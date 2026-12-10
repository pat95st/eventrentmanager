<?php

declare(strict_types=1);

namespace App\Application\Audit;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogRepositoryInterface;
use App\Domain\Audit\AuditRecord;
use App\Shared\Uuid;
use Closure;
use DateTimeImmutable;

/**
 * Single entry point for writing the audit log (migration 195). Called by
 * the auditing repository decorators (field changes, see e.g.
 * AuditingInvoiceRepository) and by handlers for business events that are
 * not a plain field update (e-mail sent, impersonation, export, ...).
 *
 * Fails closed: if the row cannot be written the exception propagates, so a
 * change inside a transaction is rolled back together with its log entry.
 */
final class AuditLogger
{
    /** @var Closure(): DateTimeImmutable */
    private readonly Closure $clock;

    /** @param (Closure(): DateTimeImmutable)|null $clock */
    public function __construct(
        private readonly AuditLogRepositoryInterface $log,
        private readonly ?AuditReferenceResolverInterface $references = null,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): DateTimeImmutable => new DateTimeImmutable();
    }

    /**
     * @param array<string, array{0: mixed, 1: mixed}> $changes field => [old, new]
     * @param array<string, mixed> $context event details (e.g. recipient)
     * @param array<string, string> $referenceKinds field => AuditReferenceResolverInterface kind
     */
    public function record(
        string $entityType,
        ?string $entityId,
        ?string $entityLabel,
        string $action,
        array $changes = [],
        array $context = [],
        array $referenceKinds = [],
        ?AuditActor $actor = null,
    ): void {
        $context += AuditContext::details();
        $refs = $this->resolveReferences($changes, $context, $referenceKinds);
        $userId = $actor !== null ? $actor->userId : AuditContext::userId();
        $userName = $actor !== null ? $actor->name : AuditContext::userName();
        if ($userId !== null && $userName === null) {
            $userName = $this->references?->names(AuditReferenceResolverInterface::USER, [$userId])[$userId] ?? null;
        }

        $this->log->append(new AuditRecord(
            id: Uuid::v4(),
            occurredAt: ($this->clock)(),
            entityType: $entityType,
            entityId: $entityId,
            entityLabel: $entityLabel,
            action: $action,
            changes: AuditSanitizer::changes($changes),
            refs: $refs,
            context: AuditSanitizer::values($context),
            userId: $userId,
            userName: $userName,
            impersonatorUserId: $actor !== null ? null : AuditContext::impersonatorUserId(),
            impersonatorName: $actor !== null ? null : AuditContext::impersonatorName(),
            channel: AuditContext::channel()->value,
            channelDetail: AuditContext::channelDetail(),
            correlationId: AuditContext::correlationId(),
        ));
    }

    /**
     * Records the difference of two snapshots. Without $action it is
     * created/updated/deleted depending on which snapshot is null. An
     * update without any changed field writes nothing.
     *
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     * @param array<string, string> $referenceKinds
     * @param array<string, mixed> $context
     * @param list<string> $ignore
     * @return bool whether a row was written
     */
    public function recordDiff(
        string $entityType,
        string $entityId,
        ?string $entityLabel,
        ?array $before,
        ?array $after,
        ?string $action = null,
        array $referenceKinds = [],
        array $context = [],
        array $ignore = ['updated_at'],
    ): bool {
        $changes = AuditDiff::fields($before, $after, $ignore);
        $action ??= $before === null ? AuditAction::CREATED : ($after === null ? AuditAction::DELETED : AuditAction::UPDATED);
        if ($action === AuditAction::UPDATED && $changes === [] && $context === []) {
            return false;
        }
        $this->record($entityType, $entityId, $entityLabel, $action, $changes, $context, $referenceKinds);

        return true;
    }

    /**
     * @param array<string, array{0: mixed, 1: mixed}> $changes
     * @param array<string, mixed> $context
     * @param array<string, string> $referenceKinds
     * @return array<string, string>
     */
    private function resolveReferences(array $changes, array $context, array $referenceKinds): array
    {
        if ($this->references === null || $referenceKinds === []) {
            return [];
        }
        $idsByKind = [];
        $collect = static function (string $field, mixed $value) use (&$idsByKind, $referenceKinds, &$collect): void {
            if (is_array($value)) {
                foreach ($value as $key => $item) {
                    $collect((string) $key, $item);
                }

                return;
            }
            $name = (string) preg_replace('/\[\d+\]$/', '', ($pos = strrpos($field, '.')) === false ? $field : substr($field, $pos + 1));
            if (isset($referenceKinds[$name]) && is_string($value) && $value !== '') {
                $idsByKind[$referenceKinds[$name]][$value] = true;
            }
        };
        foreach ($changes as $field => [$old, $new]) {
            $collect((string) $field, $old);
            $collect((string) $field, $new);
        }
        foreach ($context as $field => $value) {
            $collect((string) $field, $value);
        }

        $refs = [];
        foreach ($idsByKind as $kind => $ids) {
            $refs += $this->references->names($kind, array_map('strval', array_keys($ids)));
        }

        return $refs;
    }
}
