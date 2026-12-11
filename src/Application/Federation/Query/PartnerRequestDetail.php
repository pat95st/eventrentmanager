<?php

declare(strict_types=1);

namespace App\Application\Federation\Query;

use App\Domain\Federation\PartnerInstance;
use App\Domain\Federation\PartnerRequest;

final class PartnerRequestDetail
{
    /**
     * @param array<string, int> $shortages article id => available quantity (incoming material, pending)
     * @param list<array{id: string, name: string}> $technicians local technicians (incoming technician request)
     * @param list<array{id: string, name: string}> $trades local trades
     * @param array<string, array{articleId: string, label: string, suggested: bool}> $links outgoing material:
     *        partner article id => own article (saved link, or a suggestion by equal name when $suggested)
     */
    public function __construct(
        public readonly PartnerRequest $request,
        public readonly PartnerInstance $partner,
        public readonly array $shortages,
        public readonly array $technicians,
        public readonly array $trades,
        public readonly array $links = [],
    ) {
    }
}
