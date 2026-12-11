<?php

declare(strict_types=1);

namespace App\Application\Costing\Profitability;

use DateTimeImmutable;

/** Result of the article profitability report for a period. */
final class ArticleProfitabilityReport
{
    /**
     * @param ArticleProfitability[] $articles
     */
    public function __construct(
        public readonly DateTimeImmutable $from,
        public readonly DateTimeImmutable $to,
        public readonly DateTimeImmutable $today,
        public readonly array $articles,
        public readonly float $sellThresholdPercent,
        public readonly float $buyThresholdPercent,
        public readonly int $buyPaybackMonths,
        public readonly bool $missingRepairRate = false, // own repairs exist, but no internal hourly rate is set
    ) {
    }

    public const FILTERS = [
        'alle' => 'Alle Artikel',
        'verkaufen' => 'Verkaufskandidaten',
        'kaufen' => 'Kaufkandidaten',
        'amortisiert' => 'Amortisiert',
        'offen' => 'Noch nicht amortisiert',
    ];

    /**
     * Rows matching the filters of the report page.
     *
     * @return ArticleProfitability[]
     */
    public function filtered(string $filter, string $category = '', string $search = ''): array
    {
        $search = mb_strtolower(trim($search));

        return array_values(array_filter($this->articles, static function (ArticleProfitability $row) use ($filter, $category, $search): bool {
            if ($category !== '' && $row->category !== $category) {
                return false;
            }
            if ($search !== '' && !str_contains(mb_strtolower($row->name), $search)) {
                return false;
            }

            return match ($filter) {
                'verkaufen' => $row->sellCandidate,
                'kaufen' => $row->buyCandidate,
                'amortisiert' => $row->amortisation()->isAmortised(),
                'offen' => !$row->amortisation()->isAmortised(),
                default => true,
            };
        }));
    }

    /** @return string[] */
    public function categories(): array
    {
        $names = array_values(array_unique(array_filter(array_map(static fn (ArticleProfitability $row) => $row->category, $this->articles), static fn (?string $c) => $c !== null)));
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return $names;
    }

    public function find(string $articleId): ?ArticleProfitability
    {
        foreach ($this->articles as $article) {
            if ($article->articleId === $articleId) {
                return $article;
            }
        }

        return null;
    }
}
