<?php

declare(strict_types=1);

namespace App\Application\OrderConfirmation\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Numbering\NumberedDocumentType;
use App\Domain\Offer\OfferRepositoryInterface;
use App\Domain\OrderConfirmation\OrderConfirmation;
use App\Domain\OrderConfirmation\OrderConfirmationItem;
use App\Domain\OrderConfirmation\OrderConfirmationRepositoryInterface;
use App\Domain\OrderConfirmation\OrderConfirmationStatus;
use App\Infrastructure\Persistence\Pdo\DocumentNumberSequence;
use App\Shared\Uuid;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Übernimmt die Kopfdaten (Kunde, Veranstaltungsort, Zeitraum, Zubehör-
 * pauschale/Kombirabatt) und alle Positionen eines bestehenden Angebots 1:1
 * in eine neue Auftragsbestätigung. Since migration 205 labor time and sale
 * positions are copied as well, so the order confirmation confirms the same
 * total as the offer. $sourceOfferId dokumentiert die Herkunft, ohne
 * das Angebot selbst zu verändern (anders als
 * CreateInvoiceFromOfferHandler, das Verkaufspositionen als abgerechnet
 * markiert — hier gibt es keine vergleichbare Gegenbuchung).
 */
final class CreateOrderConfirmationFromOfferHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly OfferRepositoryInterface $offers,
        private readonly OrderConfirmationRepositoryInterface $orderConfirmations,
        private readonly DocumentNumberSequence $numberSequence,
        private readonly PDO $pdo,
        // Migration 182: the travel cost section of the offer is copied.
        private readonly ?\App\Application\TravelCost\DocumentTravelCostService $travelCosts = null,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof CreateOrderConfirmationFromOffer);

        $offer = $this->offers->findById($command->offerId);
        if ($offer === null) {
            throw new NotFoundException("Angebot \"{$command->offerId}\" wurde nicht gefunden.");
        }

        $now = new DateTimeImmutable();

        $this->pdo->beginTransaction();

        try {
            $number = $this->numberSequence->allocateNext(NumberedDocumentType::OrderConfirmation);

            $orderConfirmation = new OrderConfirmation(
                id: Uuid::v4(),
                orderConfirmationNumber: $number,
                customerId: $offer->customerId,
                eventLocation: $offer->eventLocation,
                venueId: $offer->venueId,
                startDate: $offer->startDate,
                endDate: $offer->endDate,
                status: $command->status,
                note: $offer->note,
                sourceOfferId: $offer->id,
                createdAt: $now,
                updatedAt: $now,
                accessoryFlatRateEnabled: $offer->accessoryFlatRateEnabled,
                accessoryFlatRatePercent: $offer->accessoryFlatRatePercent,
                discountType: $offer->discountType,
                discountValue: $offer->discountValue,
                // Ansprechpartner und Zahlungsart vom Angebot übernehmen
                // (Migrationen 104/106).
                contactId: $offer->contactId,
                paymentMethodId: $offer->paymentMethodId,
            );

            $this->orderConfirmations->save($orderConfirmation);

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }

        $offerItems = $this->offers->findItemsByOffer($offer->id);
        $items = array_map(
            fn ($item, $index) => new OrderConfirmationItem(
                id: Uuid::v4(),
                orderConfirmationId: $orderConfirmation->id,
                articleId: $item->articleId,
                quantity: $item->quantity,
                unitPricePerDay: $item->unitPricePerDay,
                lineNote: $item->lineNote,
                sortOrder: $index,
            ),
            $offerItems,
            array_keys($offerItems)
        );
        $this->orderConfirmations->replaceItems($orderConfirmation->id, $items);

        // Freitext-Positionen inkl. Set-/Upgrade-Positionen (Migration 113) übernehmen.
        $this->orderConfirmations->replaceFreeTextItems($orderConfirmation->id, array_map(
            fn ($item) => new \App\Domain\OrderConfirmation\OrderConfirmationFreeTextItem(
                id: Uuid::v4(),
                orderConfirmationId: $orderConfirmation->id,
                description: $item->description,
                quantity: $item->quantity,
                unitPrice: $item->unitPrice,
                sortOrder: $item->sortOrder,
                setId: $item->setId,
                setUpgradeId: $item->setUpgradeId,
            ),
            $this->offers->findFreeTextItemsByOffer($offer->id),
        ));
        // Labor time and sale positions (Migration 205).
        $laborItems = $this->offers->findLaborItemsByOffer($offer->id);
        $saleItems = $this->offers->findSaleItemsByOffer($offer->id);
        $this->orderConfirmations->replaceLaborItems($orderConfirmation->id, array_map(
            static fn ($item, $index) => new \App\Domain\OrderConfirmation\OrderConfirmationLaborItem(
                id: Uuid::v4(),
                orderConfirmationId: $orderConfirmation->id,
                laborTimeArticleId: $item->laborTimeArticleId,
                userId: $item->userId,
                hours: $item->hours,
                unitRatePerHour: $item->unitRatePerHour,
                billingUnit: $item->billingUnit,
                sortOrder: $index,
            ),
            $laborItems,
            array_keys($laborItems),
        ));
        $this->orderConfirmations->replaceSaleItems($orderConfirmation->id, array_map(
            static fn ($item, $index) => new \App\Domain\OrderConfirmation\OrderConfirmationSaleItem(
                id: Uuid::v4(),
                orderConfirmationId: $orderConfirmation->id,
                articleId: $item->articleId,
                inventoryNumberId: $item->inventoryNumberId,
                quantity: $item->quantity,
                unitPrice: $item->unitPrice,
                lineNote: $item->lineNote,
                sortOrder: $index,
            ),
            $saleItems,
            array_keys($saleItems),
        ));
        $this->travelCosts?->copy(\App\Domain\TravelCost\TravelCostDocumentType::Offer, $offer->id, \App\Domain\TravelCost\TravelCostDocumentType::OrderConfirmation, $orderConfirmation->id);

        return $orderConfirmation->id;
    }
}
