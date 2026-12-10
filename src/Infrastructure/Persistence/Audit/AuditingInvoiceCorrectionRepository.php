<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditDiff;
use App\Application\Audit\AuditLogger;
use App\Application\Audit\AuditReferenceResolverInterface as Ref;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;
use App\Domain\InvoiceCorrection\InvoiceCorrection;
use App\Domain\InvoiceCorrection\InvoiceCorrectionLine;
use App\Domain\InvoiceCorrection\InvoiceCorrectionRepositoryInterface;
use App\Domain\InvoiceCorrection\InvoiceCorrectionStatus;
use DateTimeImmutable;

/**
 * Records every write of an invoice correction / cancellation invoice in the
 * audit log (migration 195), see AuditingInvoiceRepository. Issuing
 * (number assigned), settling and sending by e-mail get their own action.
 */
final class AuditingInvoiceCorrectionRepository implements InvoiceCorrectionRepositoryInterface
{
    private const REFERENCES = ['invoice_id' => Ref::INVOICE];

    public function __construct(
        private readonly InvoiceCorrectionRepositoryInterface $inner,
        private readonly AuditLogger $audit,
    ) {
    }

    public function save(InvoiceCorrection $correction): void
    {
        $before = $this->inner->findById($correction->id);
        $this->inner->save($correction);

        $action = match (true) {
            $before === null => AuditAction::CREATED,
            $before->status !== InvoiceCorrectionStatus::Issued && $correction->status === InvoiceCorrectionStatus::Issued => AuditAction::ISSUED,
            $before->settledAt === null && $correction->settledAt !== null => AuditAction::SETTLED,
            default => AuditAction::UPDATED,
        };
        $changes = AuditDiff::fields($before !== null ? self::snapshot($before) : null, self::snapshot($correction), ['updated_at'])
            + AuditDiff::rows('lines', $before !== null ? self::lineRows($before) : [], self::lineRows($correction));
        if ($action === AuditAction::UPDATED && $changes === []) {
            return;
        }
        $this->audit->record(AuditEntityType::INVOICE_CORRECTION, $correction->id, $correction->correctionNumber, $action, $changes, [], self::REFERENCES);
    }

    public function markSent(string $id, DateTimeImmutable $sentAt, string $recipient): void
    {
        $this->inner->markSent($id, $sentAt, $recipient);
        $correction = $this->inner->findById($id);
        $this->audit->record(
            AuditEntityType::INVOICE_CORRECTION,
            $id,
            $correction?->correctionNumber,
            AuditAction::EMAILED,
            [],
            ['recipient' => $recipient, 'sent_at' => $sentAt->format('Y-m-d H:i:s')],
        );
    }

    public function delete(string $id): void
    {
        $before = $this->inner->findById($id);
        $this->inner->delete($id);
        if ($before === null) {
            return;
        }
        $this->audit->record(
            AuditEntityType::INVOICE_CORRECTION,
            $id,
            $before->correctionNumber,
            AuditAction::DELETED,
            AuditDiff::fields(self::snapshot($before), null, ['updated_at']) + AuditDiff::rows('lines', self::lineRows($before), []),
            [],
            self::REFERENCES,
        );
    }

    public function findById(string $id): ?InvoiceCorrection
    {
        return $this->inner->findById($id);
    }

    public function findByInvoice(string $invoiceId): array
    {
        return $this->inner->findByInvoice($invoiceId);
    }

    public function findAll(?string $search = null): array
    {
        return $this->inner->findAll($search);
    }

    public function findIssued(): array
    {
        return $this->inner->findIssued();
    }

    /** @return array<string, string|bool|null> */
    public static function snapshot(InvoiceCorrection $correction): array
    {
        return [
            'invoice_id' => $correction->invoiceId,
            'correction_type' => $correction->type->value,
            'status' => $correction->status->value,
            'correction_number' => $correction->correctionNumber,
            'correction_date' => $correction->correctionDate?->format('Y-m-d'),
            'reason' => $correction->reason,
            'note' => $correction->note,
            'is_small_business' => $correction->isSmallBusiness,
            'vat_rate_percent' => $correction->vatRatePercent,
            'tax_amount_fixed' => $correction->taxAmountFixed,
            'requires_settlement' => $correction->requiresSettlement,
            'settled_at' => $correction->settledAt?->format('Y-m-d'),
        ];
    }

    /** @return list<array<string, string|int>> */
    private static function lineRows(InvoiceCorrection $correction): array
    {
        $lines = array_values($correction->lines);
        usort($lines, static fn (InvoiceCorrectionLine $a, InvoiceCorrectionLine $b) => $a->sortOrder <=> $b->sortOrder);

        return array_map(static fn (InvoiceCorrectionLine $line) => [
            'description' => $line->description,
            'quantity' => $line->quantity,
            'unit_price' => $line->unitPrice,
            'sort_order' => $line->sortOrder,
        ], $lines);
    }
}
