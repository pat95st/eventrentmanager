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
 */
final class PdoRentalRevenueReadModel implements RentalRevenueReadModelInterface
{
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
                foreach ($invoiceIds as $invoiceId) {
                    $detail = $this->getInvoice->handle(new GetInvoice((string) $invoiceId));
                    $amount = $detail->totals($settings)->netTotal;
                    $net += $amount;
                    $documents[] = ['label' => 'Rechnung ' . ($detail->invoice->invoiceNumber ?? ''), 'amount' => round($amount, 2), 'href' => '/rechnungen/' . $invoiceId];
                    foreach ($this->corrections->findByInvoice((string) $invoiceId) as $correction) {
                        if (!$correction->isDraft()) {
                            $net += $correction->netTotal();
                            $documents[] = ['label' => $correction->title(), 'amount' => $correction->netTotal(), 'href' => '/rechnungskorrekturen/' . $correction->id];
                        }
                    }
                }

                return new RentalRevenue(round($net, 2), RentalRevenue::SOURCE_INVOICES, $documents);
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

                return new RentalRevenue($amount, RentalRevenue::SOURCE_OFFER, [
                    ['label' => 'Angebot ' . $detail->offer->offerNumber . ' (' . $detail->offer->status->label() . ')', 'amount' => $amount, 'href' => '/angebote/' . $offerId],
                ]);
            }
        } catch (Throwable $e) {
            error_log('[Materialverleih] Umsatz der Veranstaltung konnte nicht ermittelt werden: ' . $e->getMessage());
        }

        return RentalRevenue::none();
    }
}
