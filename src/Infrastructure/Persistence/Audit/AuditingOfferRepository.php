<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Application\Audit\AuditReferenceResolverInterface;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Offer\Offer;
use App\Domain\Offer\OfferRepositoryInterface;
use App\Domain\Offer\OfferStatus;
use PDO;

/**
 * Audit log decorator for quotes (offers) and their positions.
 * Reads are delegated unchanged.
 */
final class AuditingOfferRepository implements OfferRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly OfferRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::OFFER,
            'offers',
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
            labelColumns: ['offer_number'],
            children: [
                'items' => ['table' => 'offer_items', 'fk' => 'offer_id', 'order' => 'sort_order, id', 'ignore' => ['id']],
                'free_text_items' => ['table' => 'offer_free_text_items', 'fk' => 'offer_id', 'order' => 'sort_order, id', 'ignore' => ['id']],
                'section_texts' => ['table' => 'offer_section_texts', 'fk' => 'offer_id', 'order' => 'sort_order, id', 'ignore' => ['id']],
                'labor_items' => ['table' => 'offer_labor_items', 'fk' => 'offer_id', 'order' => 'labor_time_article_id, user_id, id', 'ignore' => ['id']],
                'sale_items' => ['table' => 'offer_sale_items', 'fk' => 'offer_id', 'order' => 'article_id, inventory_number_id, id', 'ignore' => ['id']],
            ],
            transitions: [
                ['offer_number', null, AuditAction::FINALIZED],
                ['status', 'sent', AuditAction::ISSUED],
            ],
        );
    }

    public function save(Offer $offer): void
    {
        $this->table->save($offer->id, fn () => $this->inner->save($offer));
    }

    public function findById(string $id): ?Offer
    {
        return $this->inner->findById($id);
    }

    /**
     * @return Offer[] sortiert nach Erstellungsdatum absteigend (neueste zuerst), höchstens $limit Zeilen ab $offset
     */
    public function search(?string $searchTerm, ?OfferStatus $status, int $limit, int $offset): array
    {
        return $this->inner->search($searchTerm, $status, $limit, $offset);
    }

    public function countSearch(?string $searchTerm, ?OfferStatus $status): int
    {
        return $this->inner->countSearch($searchTerm, $status);
    }

    public function delete(string $id): void
    {
        $this->table->delete($id, fn () => $this->inner->delete($id));
    }

    /**
     * @return OfferItem[]
     */
    public function findItemsByOffer(string $offerId): array
    {
        return $this->inner->findItemsByOffer($offerId);
    }

    /**
     * @param OfferItem[] $items
     */
    public function replaceItems(string $offerId, array $items): void
    {
        $this->table->saveChildren('items', $offerId, fn () => $this->inner->replaceItems($offerId, $items));
    }

    /**
     * @return OfferLaborItem[]
     */
    public function findLaborItemsByOffer(string $offerId): array
    {
        return $this->inner->findLaborItemsByOffer($offerId);
    }

    /**
     * @param OfferLaborItem[] $items
     */
    public function replaceLaborItems(string $offerId, array $items): void
    {
        $this->table->saveChildren('labor_items', $offerId, fn () => $this->inner->replaceLaborItems($offerId, $items));
    }

    /**
     * @return OfferSaleItem[]
     */
    public function findSaleItemsByOffer(string $offerId): array
    {
        return $this->inner->findSaleItemsByOffer($offerId);
    }

    /**
     * @param OfferSaleItem[] $items
     */
    public function replaceSaleItems(string $offerId, array $items): void
    {
        $this->table->saveChildren('sale_items', $offerId, fn () => $this->inner->replaceSaleItems($offerId, $items));
    }

    public function markSaleItemFulfilled(string $saleItemId, string $saleId): void
    {
        $this->table->saveChild('sale_items', $saleItemId, fn () => $this->inner->markSaleItemFulfilled($saleItemId, $saleId));
    }

    /**
     * @return OfferFreeTextItem[] sortiert nach sortOrder aufsteigend (orderedRows()-Konzept, siehe OfferDetail).
     */
    public function findFreeTextItemsByOffer(string $offerId): array
    {
        return $this->inner->findFreeTextItemsByOffer($offerId);
    }

    /**
     * @param OfferFreeTextItem[] $items
     */
    public function replaceFreeTextItems(string $offerId, array $items): void
    {
        $this->table->saveChildren('free_text_items', $offerId, fn () => $this->inner->replaceFreeTextItems($offerId, $items));
    }

    /**
     * @return OfferSectionText[] sortiert nach sortOrder aufsteigend.
     */
    public function findSectionTextsByOffer(string $offerId): array
    {
        return $this->inner->findSectionTextsByOffer($offerId);
    }

    /**
     * @param OfferSectionText[] $sectionTexts
     */
    public function replaceSectionTexts(string $offerId, array $sectionTexts): void
    {
        $this->table->saveChildren('section_texts', $offerId, fn () => $this->inner->replaceSectionTexts($offerId, $sectionTexts));
    }

    /**
     * @return Offer[]
     */
    public function findOpenForRevenueForecast(): array
    {
        return $this->inner->findOpenForRevenueForecast();
    }
}
