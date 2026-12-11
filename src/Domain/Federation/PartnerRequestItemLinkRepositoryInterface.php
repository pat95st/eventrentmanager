<?php

declare(strict_types=1);

namespace App\Domain\Federation;

/**
 * Links between the articles of an outgoing partner material request
 * (article ids of the partner installation) and our own articles
 * (migration 201). Stored separately from partner_requests.items because
 * those are exchanged with the partner and overwritten on every sync.
 */
interface PartnerRequestItemLinkRepositoryInterface
{
    /** @return array<string, string> partner article id => own article id */
    public function findByRequest(string $requestId): array;

    /**
     * @param string[] $requestIds
     * @return array<string, array<string, string>> request id => (partner article id => own article id)
     */
    public function findByRequests(array $requestIds): array;

    /**
     * Replaces all links of a request.
     *
     * @param array<string, string> $links partner article id => own article id
     */
    public function replaceForRequest(string $requestId, array $links): void;
}
