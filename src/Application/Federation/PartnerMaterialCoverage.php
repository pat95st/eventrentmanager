<?php

declare(strict_types=1);

namespace App\Application\Federation;

use App\Domain\Federation\PartnerInstanceRepositoryInterface;
use App\Domain\Federation\PartnerRequest;
use App\Domain\Federation\PartnerRequestItemLinkRepositoryInterface;
use App\Domain\Federation\PartnerRequestRepositoryInterface;
use App\Domain\Federation\PartnerRequestStatus;
use DateTimeImmutable;

/**
 * Material borrowed from partner installations (migration 201): the items
 * of an outgoing material request that are linked to one of our articles
 * count, once the partner accepted the request, towards the availability
 * of that article on every day of the request period, for all events on
 * those days (same rule as subrentals). Pending requests do not count;
 * they are only reported so that nobody asks twice.
 */
final class PartnerMaterialCoverage
{
    public function __construct(
        private readonly PartnerRequestRepositoryInterface $requests,
        private readonly PartnerRequestItemLinkRepositoryInterface $links,
        private readonly ?PartnerInstanceRepositoryInterface $partners = null,
    ) {
    }

    /**
     * Quantity covered by accepted partner requests per article and day.
     *
     * @param string[] $articleIds
     * @return array<string, array<string, int>> article id => (Y-m-d => quantity)
     */
    public function coveredByDayForArticles(array $articleIds, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $result = [];
        $from = $from->setTime(0, 0);
        $until = $until->setTime(0, 0);
        foreach ($this->linkedQuantities($articleIds, $from, $until, PartnerRequestStatus::Accepted) as [$request, $quantities]) {
            foreach ($quantities as $articleId => $quantity) {
                $day = max($request->startDate->setTime(0, 0), $from);
                $end = min($request->endDate->setTime(0, 0), $until);
                while ($day <= $end) {
                    $key = $day->format('Y-m-d');
                    $result[$articleId][$key] = ($result[$articleId][$key] ?? 0) + $quantity;
                    $day = $day->modify('+1 day');
                }
            }
        }

        return $result;
    }

    /**
     * Pending partner requests that would cover the articles in the period.
     *
     * @param string[] $articleIds
     * @return array<string, list<array{requestId: string, partnerName: string, quantity: int}>> article id => requests
     */
    public function pendingForArticles(array $articleIds, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $names = [];
        foreach ($this->partners?->findAll() ?? [] as $partner) {
            $names[$partner->id] = $partner->name;
        }
        $result = [];
        foreach ($this->linkedQuantities($articleIds, $from, $until, PartnerRequestStatus::Pending) as [$request, $quantities]) {
            foreach ($quantities as $articleId => $quantity) {
                $result[$articleId][] = [
                    'requestId' => $request->id,
                    'partnerName' => $names[$request->partnerId] ?? 'Partner',
                    'quantity' => $quantity,
                ];
            }
        }

        return $result;
    }

    /**
     * @param string[] $articleIds
     * @return list<array{0: PartnerRequest, 1: array<string, int>}> request with linked quantity per own article
     */
    private function linkedQuantities(array $articleIds, DateTimeImmutable $from, DateTimeImmutable $until, PartnerRequestStatus $status): array
    {
        if ($articleIds === []) {
            return [];
        }
        $requests = array_values(array_filter(
            $this->requests->findOpenOutgoingMaterialOverlapping($from, $until),
            static fn (PartnerRequest $r) => $r->status === $status,
        ));
        if ($requests === []) {
            return [];
        }
        $links = $this->links->findByRequests(array_map(static fn (PartnerRequest $r) => $r->id, $requests));
        $wanted = array_flip($articleIds);

        $result = [];
        foreach ($requests as $request) {
            $quantities = [];
            foreach ($request->items as $item) {
                $articleId = $links[$request->id][$item->articleId] ?? null;
                if ($articleId !== null && isset($wanted[$articleId])) {
                    $quantities[$articleId] = ($quantities[$articleId] ?? 0) + $item->quantity;
                }
            }
            if ($quantities !== []) {
                $result[] = [$request, $quantities];
            }
        }

        return $result;
    }
}
