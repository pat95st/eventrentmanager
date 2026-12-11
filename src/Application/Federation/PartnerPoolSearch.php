<?php

declare(strict_types=1);

namespace App\Application\Federation;

use App\Domain\Federation\PartnerInstance;
use App\Domain\Federation\PartnerInstanceRepositoryInterface;
use DateTimeImmutable;

/**
 * Overbooking overview: asks the material pools of all active partners for
 * articles matching the names of our short articles in a period. Only hits
 * with free quantity are kept (at most MAX_HITS per partner and article).
 * The client should use a short timeout; a partner that fails once is
 * reported as unreachable and not asked for the remaining articles.
 */
final class PartnerPoolSearch
{
    public const int MAX_HITS = 3;

    public function __construct(
        private readonly PartnerInstanceRepositoryInterface $partners,
        private readonly FederationClientInterface $client,
    ) {
    }

    /**
     * @param array<string, string> $terms own article id => search term (article name)
     * @return list<array{partnerId: string, partnerName: string, discountPercent: float, error: ?string, hits: array<string, list<array{id: string, name: string, manufacturer: ?string, available: int, total: int, dailyPrice: ?float}>>}>
     */
    public function search(DateTimeImmutable $from, DateTimeImmutable $to, array $terms): array
    {
        $result = [];
        foreach ($this->partners->findAll() as $partner) {
            if (!$partner->isActive()) {
                continue;
            }
            $entry = ['partnerId' => $partner->id, 'partnerName' => $partner->name, 'discountPercent' => $partner->discountReceived, 'error' => null, 'hits' => []];
            foreach ($terms as $articleId => $term) {
                try {
                    $entry['hits'][(string) $articleId] = $this->hits($partner, $term, $from, $to);
                } catch (FederationException $e) {
                    $entry['error'] = $e->getMessage();
                    $entry['hits'] = [];
                    break;
                }
            }
            $result[] = $entry;
        }

        return $result;
    }

    /**
     * @return list<array{id: string, name: string, manufacturer: ?string, available: int, total: int, dailyPrice: ?float}>
     * @throws FederationException
     */
    private function hits(PartnerInstance $partner, string $term, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        if ($partner->outboundToken === null) {
            throw new FederationException('Kein Zugangstoken hinterlegt.');
        }
        $query = http_build_query(['q' => $term, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'page' => 1]);
        $response = $this->client->request('GET', $partner->baseUrl, '/api/federation/v1/articles?' . $query, $partner->outboundToken);

        $hits = [];
        foreach (is_array($response['data'] ?? null) ? $response['data'] : [] as $row) {
            if (!is_array($row) || !is_scalar($row['id'] ?? null) || !is_scalar($row['name'] ?? null)) {
                continue;
            }
            $available = (int) ($row['available'] ?? 0);
            if ($available <= 0) {
                continue;
            }
            $price = $row['discounted_daily_price'] ?? $row['daily_price'] ?? null;
            $hits[] = [
                'id' => mb_substr((string) $row['id'], 0, 36),
                'name' => (string) $row['name'],
                'manufacturer' => FederationInput::text($row['manufacturer'] ?? null, 255),
                'available' => $available,
                'total' => (int) ($row['total'] ?? 0),
                'dailyPrice' => is_numeric($price) ? (float) $price : null,
            ];
            if (count($hits) >= self::MAX_HITS) {
                break;
            }
        }

        return $hits;
    }
}
