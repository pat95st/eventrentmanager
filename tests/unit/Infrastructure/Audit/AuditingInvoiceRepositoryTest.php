<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Audit;

use App\Application\Audit\AuditContext;
use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditAction;
use App\Domain\Invoice\Invoice;
use App\Domain\Invoice\InvoiceItem;
use App\Domain\Invoice\InvoiceStatus;
use App\Infrastructure\Persistence\Audit\AuditingInvoiceRepository;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Tests\Support\Fakes\InMemoryAuditLogRepository;
use Tests\Support\Fakes\InMemoryInvoiceRepository;

final class AuditingInvoiceRepositoryTest extends Unit
{
    private InMemoryAuditLogRepository $log;
    private AuditingInvoiceRepository $repository;

    protected function _before(): void
    {
        AuditContext::forSystem('test');
        $this->log = new InMemoryAuditLogRepository();
        $this->repository = new AuditingInvoiceRepository(new InMemoryInvoiceRepository(), new AuditLogger($this->log));
    }

    protected function _after(): void
    {
        AuditContext::reset();
    }

    public function testLifecycleIsRecordedWithBusinessActions(): void
    {
        $this->repository->save($this->invoice());
        $this->repository->replaceItems('inv-1', [new InvoiceItem('it-1', 'inv-1', 'art-1', 2, '10.00', null)]);

        AuditContext::newCorrelation();
        $this->repository->save($this->invoice(note: 'Bitte pünktlich'));
        $this->repository->save($this->invoice(note: 'Bitte pünktlich'));
        $this->repository->replaceItems('inv-1', [new InvoiceItem('it-1', 'inv-1', 'art-1', 3, '10.00', null)]);

        AuditContext::newCorrelation();
        $this->repository->save($this->invoice(note: 'Bitte pünktlich', number: 'RE-2026-0001', status: InvoiceStatus::Sent));
        $this->repository->save($this->invoice(note: 'Bitte pünktlich', number: 'RE-2026-0001', status: InvoiceStatus::Paid));

        $entries = $this->log->findByEntity('invoice', 'inv-1');
        self::assertSame(
            [AuditAction::CREATED, AuditAction::CREATED, AuditAction::UPDATED, AuditAction::UPDATED, AuditAction::FINALIZED, AuditAction::PAID],
            array_map(static fn ($e) => $e->action, $entries),
        );
        self::assertArrayHasKey('items[1]', $entries[1]->changes);
        self::assertSame([null, 'Bitte pünktlich'], $entries[2]->changes['note']);
        self::assertSame([2, 3], $entries[3]->changes['items[1].quantity']);
        self::assertSame([null, 'RE-2026-0001'], $entries[4]->changes['invoice_number']);
        self::assertSame('RE-2026-0001', $entries[5]->entityLabel);
    }

    public function testDeletionRecordsHeaderAndPositions(): void
    {
        $this->repository->save($this->invoice());
        $this->repository->replaceItems('inv-1', [new InvoiceItem('it-1', 'inv-1', 'art-1', 2, '10.00', null)]);

        $this->repository->delete('inv-1');

        $entries = $this->log->findByEntity('invoice', 'inv-1');
        $deleted = end($entries);
        self::assertSame(AuditAction::DELETED, $deleted->action);
        self::assertSame(['cust-1', null], $deleted->changes['customer_id']);
        self::assertArrayHasKey('items[1]', $deleted->changes);
        self::assertNull($this->repository->findById('inv-1'));
    }

    private function invoice(?string $note = null, ?string $number = null, InvoiceStatus $status = InvoiceStatus::Draft): Invoice
    {
        $now = new DateTimeImmutable('2026-12-01 10:00:00');

        return new Invoice(
            id: 'inv-1',
            customerId: 'cust-1',
            eventLocation: null,
            venueId: null,
            startDate: new DateTimeImmutable('2026-12-20'),
            endDate: new DateTimeImmutable('2026-12-21'),
            invoiceNumber: $number,
            invoiceDate: $number !== null ? new DateTimeImmutable('2026-12-22') : null,
            dueDate: null,
            buyerReference: null,
            status: $status,
            isSmallBusiness: null,
            vatRatePercent: null,
            paidAt: $status === InvoiceStatus::Paid ? new DateTimeImmutable('2026-12-30') : null,
            note: $note,
            sourceOfferId: null,
            sourceRentalId: null,
            createdAt: $now,
            updatedAt: new DateTimeImmutable(),
        );
    }
}
