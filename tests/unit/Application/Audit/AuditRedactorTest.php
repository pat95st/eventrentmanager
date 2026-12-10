<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Audit;

use App\Application\Audit\AuditChainVerifier;
use App\Application\Audit\AuditContext;
use App\Application\Audit\AuditLogger;
use App\Application\Audit\AuditRedactor;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditCheckResult;
use App\Domain\Audit\AuditRecord;
use App\Domain\Audit\AuditRedaction;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Tests\Support\Fakes\InMemoryAuditLogRepository;

final class AuditRedactorTest extends Unit
{
    protected function _after(): void
    {
        AuditContext::reset();
    }

    public function testRedactsCustomerEntriesAndReferencesButKeepsTheChainVerifiable(): void
    {
        AuditContext::forSystem('test');
        $log = new InMemoryAuditLogRepository();
        $logger = new AuditLogger($log);
        $logger->record('customer', 'c1', 'K-1', AuditAction::CREATED, ['last_name' => [null, 'Muster'], 'type' => [null, 'privat']]);
        $log->append(new AuditRecord('r2', new DateTimeImmutable(), 'voucher', 'v1', 'GUT', AuditAction::UPDATED, ['customers[c1]' => [null, ['customer_id' => 'c1']]], ['c1' => 'Max Muster', 'c9' => 'Andere'], [], null, null, null, null, 'system', null, 'x'));
        $logger->record('customer', 'c2', 'K-2', AuditAction::CREATED, ['last_name' => [null, 'Bleibt']]);

        $count = (new AuditRedactor($log, $logger))->redactCustomer('c1', 'K-1', ['contact-1']);

        self::assertSame(2, $count);
        [$own, $voucher, $other, $event] = $log->entries();
        self::assertSame(['last_name' => [null, AuditRedaction::PLACEHOLDER], 'type' => [null, AuditRedaction::PLACEHOLDER]], $own->changes);
        self::assertSame(['c1' => AuditRedaction::PLACEHOLDER, 'c9' => 'Andere'], $voucher->refs);
        self::assertSame(['customers[c1]' => [null, ['customer_id' => 'c1']]], $voucher->changes);
        self::assertSame([null, 'Bleibt'], $other->changes['last_name']);
        self::assertSame(AuditAction::REDACTED, $event->action);
        self::assertSame([1, 2], $event->context['redacted_seqs']);

        $result = (new AuditChainVerifier($log))->verify(AuditCheckResult::TRIGGER_MANUAL);
        self::assertTrue($result->ok, $result->message);
    }

    public function testDetailsAreAddedToEveryEntryOfTheOperation(): void
    {
        AuditContext::forSystem('test');
        $log = new InMemoryAuditLogRepository();
        $logger = new AuditLogger($log);

        AuditContext::withDetails(['payment_source' => 'bank_import'], fn () => $logger->record('invoice', 'i1', null, AuditAction::PAID));
        $logger->record('invoice', 'i1', null, AuditAction::UPDATED);

        [$paid, $later] = $log->entries();
        self::assertSame(['payment_source' => 'bank_import'], $paid->context);
        self::assertSame([], $later->context);
    }
}
