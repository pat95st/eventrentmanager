<?php

declare(strict_types=1);

namespace App\Infrastructure\Subrental;

use App\Application\Invoice\Query\GetInvoice;
use App\Application\Invoice\Query\GetInvoiceHandler;
use App\Application\Offer\Query\GetOffer;
use App\Application\Offer\Query\GetOfferHandler;
use App\Application\Subrental\RentalRevenue;
use App\Application\Subrental\RentalRevenueReadModelInterface;
use App\Domain\InvoiceCorrection\InvoiceCorrectionRepositoryInterface;
use App\Domain\Settings\InvoiceSettingsRepositoryInterface;
use PDO;
use Throwable;

/**
 * Net revenue of an event: finalized (sent/paid) standard invoices that
 * belong to the event (directly or via an offer converted into it) plus
 * their issued corrections (negative amounts); without such invoices the
 * accepted offer, otherwise the latest sent/draft offer of the event.
 * Since migration 203 also the purchase price of the goods sold on these
 * documents (sale positions; own price of a sold unit, else of the article).
 */
final class PdoRentalRevenueReadModel implements RentalRevenueReadModelInterface
{
    /** @var array<string, float|false> article id => purchase price (false = unknown) */
    private array $articlePrices = [];

    public function __construct(
        private readonly PDO $pdo,
        private readonly GetInvoiceHandler $getInvoice,
        private readonly GetOfferHandler $getOffer,
        private readonly InvoiceSettingsRepositoryInterface $invoiceSettings,
        private readonly InvoiceCorrectionRepositoryInterface $corrections,
    ) {
    }

    public function forRental(string $rentalId): RentalRevenue
    {
        try {
            $invoices = $this->pdo->prepare(
                "SELECT id FROM invoices
                 WHERE kind = 'standard' AND status IN ('sent', 'paid')
                   AND (source_rental_id = :rental_id
                        OR source_offer_id IN (SELECT id FROM offers WHERE converted_rental_id = :rental_id2 OR source_rental_id = :rental_id3))
                 ORDER BY invoice_date, created_at"
            );
            $invoices->execute(['rental_id' => $rentalId, 'rental_id2' => $rentalId, 'rental_id3' => $rentalId]);
            $invoiceIds = $invoices->fetchAll(PDO::FETCH_COLUMN);

            if ($invoiceIds !== []) {
                $settings = $this->invoiceSettings->get();
                $net = 0.0;
                $documents = [];
                $goods = ['cost' => 0.0, 'missing' => 0];
                foreach ($invoiceIds as $invoiceId) {
                    $detail = $this->getInvoice->handle(new GetInvoice((string) $invoiceId));
                    $amount = $detail->totals($settings)->netTotal;
                    $net += $amount;
                    $documents[] = ['label' => 'Rechnung ' . ($detail->invoice->invoiceNumber ?? ''), 'amount' => round($amount, 2), 'href' => '/rechnungen/' . $invoiceId];
                    foreach ($detail->items as $row) {
                        if (!$row->item->isRentalItem) {
                            $this->addGoods($goods, $row->item->articleId, null, $row->item->quantity);
                        }
                    }
                    foreach ($this->corrections->findByInvoice((string) $invoiceId) as $correction) {
                        if (!$correction->isDraft()) {
                            $net += $correction->netTotal();
                            $documents[] = ['label' => $correction->title(), 'amount' => $correction->netTotal(), 'href' => '/rechnungskorrekturen/' . $correction->id];
                        }
                    }
                }

                return new RentalRevenue(round($net, 2), RentalRevenue::SOURCE_INVOICES, $documents, round($goods['cost'], 2), $goods['missing']);
            }

            $offers = $this->pdo->prepare(
                "SELECT id FROM offers
                 WHERE (converted_rental_id = :rental_id OR source_rental_id = :rental_id2) AND status IN ('accepted', 'sent', 'draft')
                 ORDER BY status = 'accepted' DESC, updated_at DESC LIMIT 1"
            );
            $offers->execute(['rental_id' => $rentalId, 'rental_id2' => $rentalId]);
            $offerId = $offers->fetchColumn();
            if ($offerId !== false) {
                $detail = $this->getOffer->handle(new GetOffer((string) $offerId));
                $amount = round($detail->totals()->netTotal, 2);
                $goods = ['cost' => 0.0, 'missing' => 0];
                foreach ($detail->saleItems as $row) {
                    $this->addGoods($goods, $row->item->articleId, $row->item->inventoryNumberId, $row->item->quantity);
                }

                return new RentalRevenue($amount, RentalRevenue::SOURCE_OFFER, [
                    ['label' => 'Angebot ' . $detail->offer->offerNumber . ' (' . $detail->offer->status->label() . ')', 'amount' => $amount, 'href' => '/angebote/' . $offerId],
                ], round($goods['cost'], 2), $goods['missing']);
            }
        } catch (Throwable $e) {
            error_log('[Materialverleih] Umsatz der Veranstaltung konnte nicht ermittelt werden: ' . $e->getMessage());
        }

        return RentalRevenue::none();
    }

    /**
     * Adds the purchase price of a sold position (migration 203).
     *
     * @param array{cost: float, missing: int} $goods
     */
    private function addGoods(array &$goods, string $articleId, ?string $inventoryNumberId, int $quantity): void
    {
        $price = null;
        if ($inventoryNumberId !== null) {
            $statement = $this->pdo->prepare('SELECT purchase_price FROM inventory_numbers WHERE id = :id');
            $statement->execute(['id' => $inventoryNumberId]);
            $value = $statement->fetchColumn();
            $price = $value !== false && $value !== null ? (float) $value : null;
        }
        if ($price === null) {
            $this->articlePrices[$articleId] ??= $this->articlePrice($articleId);
            $price = $this->articlePrices[$articleId] === false ? null : $this->articlePrices[$articleId];
        }
        if ($price === null || $price <= 0) {
            $goods['missing']++;

            return;
        }
        $goods['cost'] += round($price * $quantity, 2);
    }

    private function articlePrice(string $articleId): float|false
    {
        $statement = $this->pdo->prepare('SELECT purchase_price FROM articles WHERE id = :id');
        $statement->execute(['id' => $articleId]);
        $value = $statement->fetchColumn();

        return $value !== false && $value !== null ? (float) $value : false;
    }
}
