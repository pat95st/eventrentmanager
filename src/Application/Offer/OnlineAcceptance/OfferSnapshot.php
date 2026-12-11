<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Application\Offer\Query\OfferDetail;
use App\Application\Offer\Query\OfferRow;

/**
 * Immutable record of what the customer accepted (Migration 205): positions
 * and totals of the offer at the time of acceptance, stored as JSON with the
 * acceptance (OfferCustomerResponse::$offerSnapshot), so it can be proven
 * later even if the offer is changed.
 */
final class OfferSnapshot
{
    public static function fromDetail(OfferDetail $detail): string
    {
        $offer = $detail->offer;
        $totals = $detail->totals();
        $positions = [];
        foreach ($detail->orderedRows() as $row) {
            $positions[] = self::row($row);
        }
        foreach ($detail->laborItems as $labor) {
            $positions[] = [
                'type' => 'labor',
                'description' => $labor->laborTimeArticle->name,
                'quantity' => $labor->item->hours,
                'unit' => $labor->item->billingUnit->value,
                'unitPrice' => $labor->item->unitRatePerHour,
                'total' => round($labor->lineTotal(), 2),
            ];
        }
        foreach ($detail->saleItems as $sale) {
            $positions[] = [
                'type' => 'sale',
                'description' => $sale->displayName(),
                'quantity' => $sale->item->quantity,
                'unitPrice' => $sale->item->unitPrice,
                'total' => round($sale->lineTotal(), 2),
            ];
        }

        $data = [
            'offerNumber' => $offer->offerNumber,
            'customer' => $detail->customer?->displayName(),
            'eventLocation' => $offer->eventLocation,
            'startDate' => $offer->startDate?->format('Y-m-d'),
            'endDate' => $offer->endDate?->format('Y-m-d'),
            'validUntil' => $offer->validUntil?->format('Y-m-d'),
            'updatedAt' => $offer->updatedAt->format(DATE_ATOM),
            'positions' => $positions,
            'totals' => [
                'rentalNetTotal' => round($totals->rentalNetTotal, 2),
                'freeTextTotal' => round($totals->freeTextTotal, 2),
                'accessoryFlatRateAmount' => round($totals->accessoryFlatRateAmount, 2),
                'discountAmount' => round($totals->discountAmount, 2),
                'laborTimeTotal' => round($totals->laborTimeTotal, 2),
                'saleTotal' => round($totals->saleTotal, 2),
                'travelCostTotal' => round($totals->travelCostTotal, 2),
                'netTotal' => round($totals->netTotal, 2),
                'taxAmount' => round($totals->taxAmount, 2),
                'grossTotal' => round($totals->grossTotal, 2),
            ],
        ];

        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array<string, mixed> */
    private static function row(OfferRow $row): array
    {
        $data = $row->data;

        return match (true) {
            $data instanceof \App\Application\Offer\Query\OfferItemWithArticle => [
                'type' => 'rental',
                'description' => $data->displayName(),
                'quantity' => $data->item->quantity,
                'unitPrice' => $data->item->unitPricePerDay,
                'note' => $data->item->lineNote,
                'total' => round($data->lineTotal(), 2),
            ],
            $data instanceof \App\Domain\Offer\OfferFreeTextItem => [
                'type' => 'free_text',
                'description' => $data->description,
                'quantity' => $data->quantity,
                'unitPrice' => $data->unitPrice,
                'total' => round($data->lineTotal(), 2),
            ],
            default => [
                'type' => 'section',
                'description' => $data->heading,
            ],
        };
    }
}
