<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Audit;

use App\Application\Audit\AuditChainVerifier;
use App\Application\Audit\AuditContext;
use App\Application\Audit\AuditLogger;
use App\Application\Audit\AuditPurger;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditCheckResult;
use App\Domain\Audit\AuditRecord;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Tests\Support\Fakes\InMemoryAuditLogRepository;

final class AuditChainVerifierTest extends Unit
{
    private InMemoryAuditLogRepository $log;
    private AuditChainVerifier $verifier;
    private DateTimeImmutable $now;

    protected function _before(): void
    {
        AuditContext::forSystem('test');
        $this->log = new InMemoryAuditLogRepository();
        $this->verifier = new AuditChainVerifier($this->log);
        $this->now = new DateTimeImmutable('2026-12-10 10:00:00');
        $logger = new AuditLogger($this->log, null, fn () => $this->now);
        foreach (['i1', 'i2', 'i3'] as $id) {
            $logger->record('invoice', $id, null, AuditAction::CREATED, ['total' => [null, '10.00']]);
        }
    }

    protected function _after(): void
    {
        AuditContext::reset();
    }

    public function testIntactChainPassesAndIsStored(): void
    {
        $result = $this->verifier->verify(AuditCheckResult::TRIGGER_MANUAL);

        self::assertTrue($result->ok, $result->message);
        self::assertSame(3, $result->checkedEntries);
        self::assertSame($result, $this->log->latestCheck());
    }

    public function testChangedPayloadIsDetected(): void
    {
        $this->log->rows[2]['changes'] = '{"total":[null,"1.00"]}';

        $result = $this->verifier->verify(AuditCheckResult::TRIGGER_MANUAL);

        self::assertFalse($result->ok);
        self::assertSame(2, $result->brokenSeq);
    }

    public function testChangedMetadataIsDetected(): void
    {
        $this->log->rows[1]['user_name'] = 'Someone else';

        self::assertSame(1, $this->verifier->verify(AuditCheckResult::TRIGGER_MANUAL)->brokenSeq);
    }

    public function testDeletedRowsAreDetected(): void
    {
        unset($this->log->rows[2]);
        self::assertFalse($this->verifier->verify(AuditCheckResult::TRIGGER_MANUAL)->ok);
    }

    public function testDeletedNewestRowIsDetectedViaHead(): void
    {
        unset($this->log->rows[3]);
        $result = $this->verifier->verify(AuditCheckResult::TRIGGER_MANUAL);

        self::assertFalse($result->ok);
        self::assertStringContainsString('neueste', $result->message);
    }

    public function testDeletedFirstRowIsDetected(): void
    {
        unset($this->log->rows[1]);

        self::assertFalse($this->verifier->verify(AuditCheckResult::TRIGGER_MANUAL)->ok);
    }

    public function testPendingRowsAreSealedBeforeVerification(): void
    {
        $this->log->addPending(new AuditRecord('m1', $this->now, 'logbook_entry', 'l1', null, AuditAction::CREATED, [], [], [], 'u1', 'X', null, null, 'web', null, 'm1'));

        $result = $this->verifier->verify(AuditCheckResult::TRIGGER_SCHEDULED);

        self::assertTrue($result->ok, $result->message);
        self::assertSame(4, $result->checkedEntries);
        self::assertNotNull($this->log->rows[4]['hash']);
    }

    public function testPurgeLeavesAnAnchorAndTheRestStaysVerifiable(): void
    {
        $deleted = (new AuditPurger($this->log))->purge($this->now->modify('+10 years +1 day'));

        self::assertSame(3, $deleted);
        self::assertCount(1, $this->log->rows);
        $anchor = $this->log->latestPurgeAnchor();
        self::assertSame(3, $anchor['last_purged_seq']);
        $result = $this->verifier->verify(AuditCheckResult::TRIGGER_MANUAL);
        self::assertTrue($result->ok, $result->message);
    }

    public function testPurgeKeepsEntriesInsideRetention(): void
    {
        self::assertSame(0, (new AuditPurger($this->log))->purge($this->now->modify('+9 years')));
        self::assertCount(3, $this->log->rows);
    }
}
