<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\Federation\PartnerRequestItemLinkRepositoryInterface;

final class InMemoryPartnerRequestItemLinkRepository implements PartnerRequestItemLinkRepositoryInterface
{
    /** @var array<string, array<string, string>> */
    public array $links = [];

    public function findByRequest(string $requestId): array
    {
        return $this->links[$requestId] ?? [];
    }

    public function findByRequests(array $requestIds): array
    {
        return array_intersect_key($this->links, array_flip($requestIds));
    }

    public function replaceForRequest(string $requestId, array $links): void
    {
        $links = array_filter($links, static fn (string $articleId) => $articleId !== '');
        if ($links === []) {
            unset($this->links[$requestId]);

            return;
        }
        $this->links[$requestId] = array_map('strval', $links);
    }
}
