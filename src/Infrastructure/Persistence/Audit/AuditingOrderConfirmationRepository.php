<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Application\Audit\AuditReferenceResolverInterface;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;
use App\Domain\OrderConfirmation\OrderConfirmation;
use App\Domain\OrderConfirmation\OrderConfirmationRepositoryInterface;
use App\Domain\OrderConfirmation\OrderConfirmationStatus;
use PDO;

/**
 * Audit log decorator for order confirmations and their positions.
 * Reads are delegated unchanged.
 */
final class AuditingOrderConfirmationRepository implements OrderConfirmationRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly OrderConfirmationRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::ORDER_CONFIRMATION,
            'order_confirmations',
            references: [
                'customer_id' => AuditReferenceResolverInterface::CUSTOMER,
                'contact_id' => AuditReferenceResolverInterface::CUSTOMER_CONTACT,
                'venue_id' => AuditReferenceResolverInterface::VENUE,
                'payment_method_id' => AuditReferenceResolverInterface::PAYMENT_METHOD,
                'article_id' => AuditReferenceResolverInterface::ARTICLE,
                'labor_time_article_id' => AuditReferenceResolverInterface::LABOR_TIME_ARTICLE,
                'source_offer_id' => AuditReferenceResolverInterface::OFFER,
                'source_rental_id' => AuditReferenceResolverInterface::RENTAL,
                'converted_rental_id' => AuditReferenceResolverInterface::RENTAL,
                'sale_id' => AuditReferenceResolverInterface::SALE,
            ],
            labelColumns: ['order_confirmation_number'],
            children: [
                'items' => ['table' => 'order_confirmation_items', 'fk' => 'order_confirmation_id', 'order' => 'sort_order, id', 'ignore' => ['id']],
                'free_text_items' => ['table' => 'order_confirmation_free_text_items', 'fk' => 'order_confirmation_id', 'order' => 'sort_order, id', 'ignore' => ['id']],
                'section_texts' => ['table' => 'order_confirmation_section_texts', 'fk' => 'order_confirmation_id', 'order' => 'sort_order, id', 'ignore' => ['id']],
                'labor_items' => ['table' => 'order_confirmation_labor_items', 'fk' => 'order_confirmation_id', 'order' => 'sort_order, id', 'ignore' => ['id']],
                'sale_items' => ['table' => 'order_confirmation_sale_items', 'fk' => 'order_confirmation_id', 'order' => 'sort_order, id', 'ignore' => ['id']],
            ],
            transitions: [
                ['order_confirmation_number', null, AuditAction::FINALIZED],
                ['status', 'sent', AuditAction::ISSUED],
                ['status', 'cancelled', AuditAction::CANCELLED],
            ],
        );
    }

    public function save(OrderConfirmation $orderConfirmation): void
    {
        $this->table->save($orderConfirmation->id, fn () => $this->inner->save($orderConfirmation));
    }

    public function findById(string $id): ?OrderConfirmation
    {
        return $this->inner->findById($id);
    }

    /**
     * @return OrderConfirmation[] sortiert nach Erstellungsdatum absteigend, höchstens $limit Zeilen ab $offset
     */
    public function search(?string $searchTerm, ?OrderConfirmationStatus $status, int $limit, int $offset): array
    {
        return $this->inner->search($searchTerm, $status, $limit, $offset);
    }

    public function countSearch(?string $searchTerm, ?OrderConfirmationStatus $status): int
    {
        return $this->inner->countSearch($searchTerm, $status);
    }

    public function delete(string $id): void
    {
        $this->table->delete($id, fn () => $this->inner->delete($id));
    }

    /**
     * @return OrderConfirmationItem[] sortiert nach sortOrder
     */
    public function findItemsByOrderConfirmation(string $orderConfirmationId): array
    {
        return $this->inner->findItemsByOrderConfirmation($orderConfirmationId);
    }

    /**
     * @param OrderConfirmationItem[] $items
     */
    public function replaceItems(string $orderConfirmationId, array $items): void
    {
        $this->table->saveChildren('items', $orderConfirmationId, fn () => $this->inner->replaceItems($orderConfirmationId, $items));
    }

    /**
     * @return OrderConfirmationFreeTextItem[] sortiert nach sortOrder
     */
    public function findFreeTextItemsByOrderConfirmation(string $orderConfirmationId): array
    {
        return $this->inner->findFreeTextItemsByOrderConfirmation($orderConfirmationId);
    }

    /**
     * @param OrderConfirmationFreeTextItem[] $items
     */
    public function replaceFreeTextItems(string $orderConfirmationId, array $items): void
    {
        $this->table->saveChildren('free_text_items', $orderConfirmationId, fn () => $this->inner->replaceFreeTextItems($orderConfirmationId, $items));
    }

    /**
     * @return OrderConfirmationSectionText[] sortiert nach sortOrder
     */
    public function findSectionTextsByOrderConfirmation(string $orderConfirmationId): array
    {
        return $this->inner->findSectionTextsByOrderConfirmation($orderConfirmationId);
    }

    /**
     * @param OrderConfirmationSectionText[] $sectionTexts
     */
    public function replaceSectionTexts(string $orderConfirmationId, array $sectionTexts): void
    {
        $this->table->saveChildren('section_texts', $orderConfirmationId, fn () => $this->inner->replaceSectionTexts($orderConfirmationId, $sectionTexts));
    }

    /**
     * @return OrderConfirmation[]
     */
    public function findNotCancelledForRevenueForecast(): array
    {
        return $this->inner->findNotCancelledForRevenueForecast();
    }

    /**
     * @return string[]
     */
    public function findSourceOfferIds(): array
    {
        return $this->inner->findSourceOfferIds();
    }

    public function findLaborItemsByOrderConfirmation(string $orderConfirmationId): array
    {
        return $this->inner->findLaborItemsByOrderConfirmation($orderConfirmationId);
    }

    public function replaceLaborItems(string $orderConfirmationId, array $items): void
    {
        $this->table->saveChildren('labor_items', $orderConfirmationId, fn () => $this->inner->replaceLaborItems($orderConfirmationId, $items));
    }

    public function findSaleItemsByOrderConfirmation(string $orderConfirmationId): array
    {
        return $this->inner->findSaleItemsByOrderConfirmation($orderConfirmationId);
    }

    public function replaceSaleItems(string $orderConfirmationId, array $items): void
    {
        $this->table->saveChildren('sale_items', $orderConfirmationId, fn () => $this->inner->replaceSaleItems($orderConfirmationId, $items));
    }

    public function findBySourceOfferId(string $offerId): array
    {
        return $this->inner->findBySourceOfferId($offerId);
    }
}
