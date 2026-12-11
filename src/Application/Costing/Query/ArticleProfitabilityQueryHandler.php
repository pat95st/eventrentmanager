<?php

declare(strict_types=1);

namespace App\Application\Costing\Query;

use App\Application\Costing\Profitability\ArticleProfitabilityCalculator;
use App\Application\Costing\Profitability\ArticleProfitabilityReport;
use App\Application\Costing\Profitability\ProfitabilityDataReadModelInterface;
use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Domain\Costing\CostingSettingsRepositoryInterface;
use DateTimeImmutable;

final class ArticleProfitabilityQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private readonly ProfitabilityDataReadModelInterface $data,
        private readonly CostingSettingsRepositoryInterface $settings,
        private readonly ?DateTimeImmutable $today = null,
    ) {
    }

    /** @param GetArticleProfitability $query */
    public function handle(QueryInterface $query): ArticleProfitabilityReport
    {
        if (!$query instanceof GetArticleProfitability) {
            throw new \InvalidArgumentException('Unexpected query ' . $query::class);
        }
        $settings = $this->settings->get();
        $today = ($this->today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $to = ($query->to ?? $today)->setTime(0, 0);
        $from = ($query->from ?? $to->modify('-' . max(1, $settings->profitabilityMonths) . ' months')->modify('+1 day'))->setTime(0, 0);
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return ArticleProfitabilityCalculator::calculate($this->data->load($query->articleId), $settings, $from, $to, $today);
    }
}
