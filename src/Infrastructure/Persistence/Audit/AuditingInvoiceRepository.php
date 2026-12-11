<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditContext;
use App\Application\Audit\AuditDiff;
use App\Application\Audit\AuditLogger;
use App\Application\Audit\AuditReferenceResolverInterface as Ref;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Invoice\Invoice;
use App\Domain\Invoice\InvoiceFreeTextItem;
use App\Domain\Invoice\InvoiceItem;
use App\Domain\Invoice\InvoiceLaborItem;
use App\Domain\Invoice\InvoiceRepositoryInterface;
use App\Domain\Invoice\InvoiceSectionText;
use App\Domain\Invoice\InvoiceStatus;
use DateTimeImmutable;

/**
 * Records every write of an invoice in the audit log (migration 195):
 * header fields, items, labor items, free text items and section texts,
 * with technical field names (decision F18). Wraps the real repository, so
 * every path (web, REST API, MCP, bank import, online payment webhook,
 * cron jobs) is covered without touching the handlers.
 *
 * Status transitions get their own action: assigning the invoice number is
 * the legally relevant "Festschreibung" (finalized), plus paid/cancelled.
 */
final class AuditingInvoiceRepository implements InvoiceRepositoryInterface
{
    public const REFERENCES = [
        'customer_id' => Ref::CUSTOMER,
        'venue_id' => Ref::VENUE,
        'contact_id' => Ref::CUSTOMER_CONTACT,
        'bank_account_id' => Ref::BANK_ACCOUNT,
        'payment_method_id' => Ref::PAYMENT_METHOD,
        'source_offer_id' => Ref::OFFER,
        'source_rental_id' => Ref::RENTAL,
        'article_id' => Ref::ARTICLE,
        'labor_time_article_id' => Ref::LABOR_TIME_ARTICLE,
        'user_id' => Ref::USER,
        'set_id' => Ref::ARTICLE_SET,
    ];

    /** @var array<string, string> invoice id => correlation id of its creation: positions saved in the same request count as "created" */
    private array $createdIn = [];

    public function __construct(
        private readonly InvoiceRepositoryInterface $inner,
        private readonly AuditLogger $audit,
    ) {
    }

    public function save(Invoice $invoice): void
    {
        $before = $this->inner->findById($invoice->id);
        $this->inner->save($invoice);

        $action = match (true) {
            $before === null => AuditAction::CREATED,
            $before->invoiceNumber === null && $invoice->invoiceNumber !== null => AuditAction::FINALIZED,
            $before->status !== InvoiceStatus::Paid && $invoice->status === InvoiceStatus::Paid => AuditAction::PAID,
            $before->status !== InvoiceStatus::Cancelled && $invoice->status === InvoiceStatus::Cancelled => AuditAction::CANCELLED,
            default => AuditAction::UPDATED,
        };
        if ($before === null) {
            $this->createdIn[$invoice->id] = AuditContext::correlationId();
        }
        $this->audit->recordDiff(
            AuditEntityType::INVOICE,
            $invoice->id,
            $invoice->invoiceNumber,
            $before !== null ? self::snapshot($before) : null,
            self::snapshot($invoice),
            $action,
            self::REFERENCES,
        );
    }

    public function delete(string $id): void
    {
        $before = $this->inner->findById($id);
        $positions = $before !== null ? $this->positionChanges($id) : [];
        $this->inner->delete($id);
        if ($before === null) {
            return;
        }
        $this->audit->record(
            AuditEntityType::INVOICE,
            $id,
            $before->invoiceNumber,
            AuditAction::DELETED,
            AuditDiff::fields(self::snapshot($before), null, ['updated_at']) + $positions,
            [],
            self::REFERENCES,
        );
    }

    public function replaceItems(string $invoiceId, array $items): void
    {
        $before = array_map(self::itemRow(...), $this->inner->findItemsByInvoice($invoiceId));
        $this->inner->replaceItems($invoiceId, $items);
        $this->recordRows($invoiceId, AuditDiff::rows('items', $before, array_map(self::itemRow(...), array_values($items))));
    }

    public function replaceLaborItems(string $invoiceId, array $items): void
    {
        $before = array_map(self::laborRow(...), $this->inner->findLaborItemsByInvoice($invoiceId));
        $this->inner->replaceLaborItems($invoiceId, $items);
        $this->recordRows($invoiceId, AuditDiff::rows('labor_items', $before, array_map(self::laborRow(...), array_values($items))));
    }

    public function replaceFreeTextItems(string $invoiceId, array $items): void
    {
        $before = array_map(self::freeTextRow(...), $this->inner->findFreeTextItemsByInvoice($invoiceId));
        $this->inner->replaceFreeTextItems($invoiceId, $items);
        $this->recordRows($invoiceId, AuditDiff::rows('free_text_items', $before, array_map(self::freeTextRow(...), array_values($items))));
    }

    public function replaceSectionTexts(string $invoiceId, array $sectionTexts): void
    {
        $before = array_map(self::sectionRow(...), $this->inner->findSectionTextsByInvoice($invoiceId));
        $this->inner->replaceSectionTexts($invoiceId, $sectionTexts);
        $this->recordRows($invoiceId, AuditDiff::rows('section_texts', $before, array_map(self::sectionRow(...), array_values($sectionTexts))));
    }

    // --- reads: delegated unchanged --------------------------------------

    public function findById(string $id): ?Invoice
    {
        return $this->inner->findById($id);
    }

    public function findByInvoiceNumber(string $invoiceNumber): ?Invoice
    {
        return $this->inner->findByInvoiceNumber($invoiceNumber);
    }

    public function findSentUnpaid(): array
    {
        return $this->inner->findSentUnpaid();
    }

    public function search(?string $searchTerm, ?InvoiceStatus $status, int $limit, int $offset): array
    {
        return $this->inner->search($searchTerm, $status, $limit, $offset);
    }

    public function countSearch(?string $searchTerm, ?InvoiceStatus $status): int
    {
        return $this->inner->countSearch($searchTerm, $status);
    }

    public function findItemsByInvoice(string $invoiceId): array
    {
        return $this->inner->findItemsByInvoice($invoiceId);
    }

    public function findLaborItemsByInvoice(string $invoiceId): array
    {
        return $this->inner->findLaborItemsByInvoice($invoiceId);
    }

    public function findOverdue(): array
    {
        return $this->inner->findOverdue();
    }

    public function findDueSoon(int $leadDays): array
    {
        return $this->inner->findDueSoon($leadDays);
    }

    public function findPaidBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return $this->inner->findPaidBetween($from, $to);
    }

    public function findFinalizedBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return $this->inner->findFinalizedBetween($from, $to);
    }

    public function findFreeTextItemsByInvoice(string $invoiceId): array
    {
        return $this->inner->findFreeTextItemsByInvoice($invoiceId);
    }

    public function findSectionTextsByInvoice(string $invoiceId): array
    {
        return $this->inner->findSectionTextsByInvoice($invoiceId);
    }

    public function findNotCancelledForRevenueForecast(): array
    {
        return $this->inner->findNotCancelledForRevenueForecast();
    }

    public function findSourceOfferIds(): array
    {
        return $this->inner->findSourceOfferIds();
    }

    // --- snapshots ---------------------------------------------------------

    /** @return array<string, string|int|bool|null> column => value */
    public static function snapshot(Invoice $invoice): array
    {
        return [
            'customer_id' => $invoice->customerId,
            'event_location' => $invoice->eventLocation,
            'venue_id' => $invoice->venueId,
            'start_date' => $invoice->startDate?->format('Y-m-d'),
            'end_date' => $invoice->endDate?->format('Y-m-d'),
            'invoice_number' => $invoice->invoiceNumber,
            'invoice_date' => $invoice->invoiceDate?->format('Y-m-d'),
            'due_date' => $invoice->dueDate?->format('Y-m-d'),
            'order_date' => $invoice->orderDate?->format('Y-m-d'),
            'buyer_reference' => $invoice->buyerReference,
            'status' => $invoice->status->value,
            'is_small_business' => $invoice->isSmallBusiness,
            'vat_rate_percent' => $invoice->vatRatePercent,
            'accessory_flat_rate_enabled' => $invoice->accessoryFlatRateEnabled,
            'accessory_flat_rate_percent' => $invoice->accessoryFlatRatePercent,
            'discount_type' => $invoice->discountType,
            'discount_value' => $invoice->discountValue,
            'flat_rate_enabled' => $invoice->flatRateEnabled,
            'flat_rate_amount' => $invoice->flatRateAmount,
            'shipping_amount' => $invoice->shippingAmount,
            'paid_at' => $invoice->paidAt?->format('Y-m-d H:i:s'),
            'note' => $invoice->note,
            'closing_text' => $invoice->closingText,
            'source_offer_id' => $invoice->sourceOfferId,
            'source_rental_id' => $invoice->sourceRentalId,
            'contact_id' => $invoice->contactId,
            'bank_account_id' => $invoice->bankAccountId,
            'payment_method_id' => $invoice->paymentMethodId,
            'logistics_method' => $invoice->logisticsMethod,
            'logistics_date1' => $invoice->logisticsDate1?->format('Y-m-d H:i:s'),
            'logistics_date2' => $invoice->logisticsDate2?->format('Y-m-d H:i:s'),
            'kind' => $invoice->kind->value,
            'not_taxable' => $invoice->notTaxable,
        ];
    }

    /** @return array<string, string|int|bool|null> */
    private static function itemRow(InvoiceItem $item): array
    {
        return [
            'article_id' => $item->articleId,
            'quantity' => $item->quantity,
            'unit_price_per_day' => $item->unitPricePerDay,
            'line_note' => $item->lineNote,
            'sort_order' => $item->sortOrder,
            'is_rental_item' => $item->isRentalItem,
        ];
    }

    /** @return array<string, string|int|bool|null> */
    private static function laborRow(InvoiceLaborItem $item): array
    {
        return [
            'labor_time_article_id' => $item->laborTimeArticleId,
            'user_id' => $item->userId,
            'hours' => $item->hours,
            'unit_rate_per_hour' => $item->unitRatePerHour,
            'billing_unit' => $item->billingUnit->value,
        ];
    }

    /** @return array<string, string|int|bool|null> */
    private static function freeTextRow(InvoiceFreeTextItem $item): array
    {
        return [
            'description' => $item->description,
            'quantity' => $item->quantity,
            'unit_price' => $item->unitPrice,
            'sort_order' => $item->sortOrder,
            'set_id' => $item->setId,
            'set_upgrade_id' => $item->setUpgradeId,
        ];
    }

    /** @return array<string, string|int|bool|null> */
    private static function sectionRow(InvoiceSectionText $text): array
    {
        return ['heading' => $text->heading, 'sort_order' => $text->sortOrder];
    }

    /**
     * All positions of an invoice as changes from/to nothing (for deletion).
     *
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    private function positionChanges(string $invoiceId): array
    {
        return AuditDiff::rows('items', array_map(self::itemRow(...), $this->inner->findItemsByInvoice($invoiceId)), [])
            + AuditDiff::rows('labor_items', array_map(self::laborRow(...), $this->inner->findLaborItemsByInvoice($invoiceId)), [])
            + AuditDiff::rows('free_text_items', array_map(self::freeTextRow(...), $this->inner->findFreeTextItemsByInvoice($invoiceId)), [])
            + AuditDiff::rows('section_texts', array_map(self::sectionRow(...), $this->inner->findSectionTextsByInvoice($invoiceId)), []);
    }

    /** @param array<string, array{0: mixed, 1: mixed}> $changes */
    private function recordRows(string $invoiceId, array $changes): void
    {
        if ($changes === []) {
            return;
        }
        $invoice = $this->inner->findById($invoiceId);
        $this->audit->record(
            AuditEntityType::INVOICE,
            $invoiceId,
            $invoice?->invoiceNumber,
            ($this->createdIn[$invoiceId] ?? null) === AuditContext::correlationId() ? AuditAction::CREATED : AuditAction::UPDATED,
            $changes,
            [],
            self::REFERENCES,
        );
    }
}
