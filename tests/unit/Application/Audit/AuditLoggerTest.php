<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Audit;

use App\Application\Audit\AuditActor;
use App\Application\Audit\AuditContext;
use App\Application\Audit\AuditLogger;
use App\Application\Audit\AuditReferenceResolverInterface;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditChannel;
use App\Domain\Audit\AuditHash;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Tests\Support\Fakes\InMemoryAuditLogRepository;

final class AuditLoggerTest extends Unit
{
    private InMemoryAuditLogRepository $log;
    private AuditLogger $logger;

    protected function _before(): void
    {
        AuditContext::forSystem('test');
        $this->log = new InMemoryAuditLogRepository();
        $resolver = new class () implements AuditReferenceResolverInterface {
            public function names(string $kind, array $ids): array
            {
                $names = ['customer' => ['c1' => 'Muster GmbH', 'c2' => 'Beispiel AG'], 'user' => ['u1' => 'Erika Admin']];

                return array_intersect_key($names[$kind] ?? [], array_flip($ids));
            }
        };
        $this->logger = new AuditLogger($this->log, $resolver, static fn () => new DateTimeImmutable('2026-12-10 10:00:00'));
    }

    protected function _after(): void
    {
        AuditContext::reset();
    }

    public function testRecordsDiffWithReferenceNamesAndContext(): void
    {
        $written = $this->logger->recordDiff('invoice', 'i1', 'RE-1', ['customer_id' => 'c1', 'note' => 'a'], ['customer_id' => 'c2', 'note' => 'a'], referenceKinds: ['customer_id' => 'customer']);

        self::assertTrue($written);
        $entry = $this->log->entries()[0];
        self::assertSame(AuditAction::UPDATED, $entry->action);
        self::assertSame(['customer_id' => ['c1', 'c2']], $entry->changes);
        self::assertSame(['c1' => 'Muster GmbH', 'c2' => 'Beispiel AG'], $entry->refs);
        self::assertSame(AuditChannel::System->value, $entry->channel);
        self::assertSame('test', $entry->channelDetail);
        self::assertSame('2026-12-10 10:00:00', $entry->occurredAt->format('Y-m-d H:i:s'));
        self::assertNotNull($entry->hash);
    }

    public function testUpdateWithoutChangesWritesNothing(): void
    {
        self::assertFalse($this->logger->recordDiff('invoice', 'i1', null, ['a' => '1.0'], ['a' => '1']));
        self::assertSame([], $this->log->rows);
    }

    public function testActorOverrideResolvesNameAndSharesCorrelation(): void
    {
        $this->logger->record('logbook_entry', 'l1', null, AuditAction::CREATED, ['km' => [null, 5]], actor: new AuditActor('u1', null));
        $this->logger->record('logbook_entry', 'l2', null, AuditAction::CREATED);

        [$first, $second] = $this->log->entries();
        self::assertSame('u1', $first->userId);
        self::assertSame('Erika Admin', $first->userName);
        self::assertNull($second->userId);
        self::assertSame($first->correlationId, $second->correlationId);

        AuditContext::newCorrelation();
        $this->logger->record('logbook_entry', 'l3', null, AuditAction::CREATED);
        self::assertNotSame($first->correlationId, $this->log->entries()[2]->correlationId);
    }

    public function testRowsFormAChain(): void
    {
        $this->logger->record('invoice', 'i1', null, AuditAction::CREATED);
        $this->logger->record('invoice', 'i1', null, AuditAction::FINALIZED);

        self::assertSame(AuditHash::GENESIS, $this->log->rows[1]['prev_hash']);
        self::assertSame($this->log->rows[1]['hash'], $this->log->rows[2]['prev_hash']);
        self::assertSame($this->log->rows[2]['hash'], $this->log->head()['lastHash']);
    }

    public function testSecretsInContextAreReplaced(): void
    {
        $this->logger->record('user', 'u1', null, AuditAction::UPDATED, ['password_hash' => ['x', 'y']], ['api_key' => 'abc']);

        $entry = $this->log->entries()[0];
        self::assertSame(['***', '***'], $entry->changes['password_hash']);
        self::assertSame('***', $entry->context['api_key']);
    }
}
