<?php

declare(strict_types=1);

namespace App\Application\Overbooking;

use App\Application\Subrental\ArticleShortage;
use DateTimeImmutable;

/** One article that is short in an event, with hints and suggestions. */
final class OverbookedArticle
{
    /**
     * @param list<array{rentalId: string, eventName: string, startDate: DateTimeImmutable, endDate: DateTimeImmutable, quantity: int}> $competitors
     *        other events that plan the article on the tightest day
     * @param list<array{requestId: string, partnerName: string, quantity: int}> $pendingPartnerRequests open requests (do not count)
     * @param list<array{id: string, number: string, quantity: int}> $subrentalDrafts drafts with the article (do not count)
     * @param list<AlternativeSuggestion> $alternatives
     * @param list<SupplierSuggestion> $suppliers
     */
    public function __construct(
        public readonly ArticleShortage $shortage,
        public readonly DateTimeImmutable $tightestDay,
        public readonly array $competitors,
        public readonly array $pendingPartnerRequests,
        public readonly array $subrentalDrafts,
        public readonly array $alternatives,
        public readonly array $suppliers,
        /** Planned minus already issued pieces: the most that can be moved to an alternative. */
        public readonly int $movable,
    ) {
    }
}
