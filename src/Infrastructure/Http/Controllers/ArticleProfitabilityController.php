<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Costing\Profitability\ArticleProfitability;
use App\Application\Costing\Profitability\ArticleProfitabilityReport;
use App\Application\Costing\Query\GetArticleProfitability;
use App\Application\Query\QueryBus;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;
use DateTimeImmutable;

/** Berichte › Artikel-Rentabilität (migration 204), administrators only. */
final class ArticleProfitabilityController
{
    public function __construct(private readonly QueryBus $queries)
    {
    }

    public function index(Request $request): void
    {
        [$report, $filter] = $this->build($request);

        echo View::page('reporting/article-profitability', [
            'report' => $report,
            'rows' => $report->filtered($filter['filter'], $filter['category'], $filter['search']),
            'filter' => $filter,
        ], activeNav: 'article-profitability', title: 'Artikel-Rentabilität');
    }

    public function csv(Request $request): void
    {
        [$report, $filter] = $this->build($request);
        $rows = $report->filtered($filter['filter'], $filter['category'], $filter['search']);

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            Response::serverError();

            return;
        }
        fwrite($handle, "\xEF\xBB\xBF");
        $number = static fn (?float $value, int $decimals = 2): string => $value === null ? '' : number_format($value, $decimals, ',', '');
        fputcsv($handle, [
            'Artikel', 'Kategorie', 'Inventurnummer', 'Status', 'Einkaufspreis', 'Reparaturkosten', 'Mieterlös', 'Verkaufserlös',
            'Amortisation %', 'Amortisiert', 'Prognose (Monate)', 'Auslastung %', 'Vermietungen', 'RMA-Tage', 'Letzte Vermietung',
            'Fremdanmietung', 'Empfehlung',
        ], ';', '"', '');
        foreach ($rows as $row) {
            $amortisation = $row->amortisation();
            $progress = $amortisation->progress();
            $utilisation = $row->utilisation();
            fputcsv($handle, [
                $row->name,
                $row->category ?? '',
                '',
                $row->active ? $row->activeUnitCount() . '/' . $row->unitCount() . ' aktiv' : 'Artikel inaktiv',
                $number($row->purchaseTotal()),
                $number($row->repairCosts()),
                $number($row->revenue()),
                $number($row->saleProceeds()),
                $number($progress !== null ? $progress * 100 : null, 1),
                $amortisation->isAmortised() ? 'ja' : 'nein',
                (string) ($amortisation->forecastMonths() ?? ''),
                $number($utilisation !== null ? $utilisation * 100 : null, 1),
                (string) $row->rentals,
                (string) $row->rmaDays(),
                $row->lastRentalOn !== null ? (new DateTimeImmutable($row->lastRentalOn))->format('d.m.Y') : '',
                $number($row->subrentalCost),
                self::recommendation($row),
            ], ';', '"', '');
            foreach ($row->units as $unit) {
                $unitAmortisation = $unit->amortisation();
                $unitProgress = $unitAmortisation->progress();
                $unitUtilisation = $unit->utilisation();
                fputcsv($handle, [
                    $row->name,
                    $row->category ?? '',
                    $unit->number,
                    $unit->statusLabel(),
                    $number($unit->purchasePrice),
                    $number($unit->repairCosts),
                    $number($unit->revenue),
                    $number($unit->saleProceeds),
                    $number($unitProgress !== null ? $unitProgress * 100 : null, 1),
                    $unitAmortisation->isAmortised() ? 'ja' : 'nein',
                    (string) ($unitAmortisation->forecastMonths() ?? ''),
                    $number($unitUtilisation !== null ? $unitUtilisation * 100 : null, 1),
                    (string) $unit->rentals,
                    (string) $unit->rmaDays,
                    $unit->lastRentalOn !== null ? (new DateTimeImmutable($unit->lastRentalOn))->format('d.m.Y') : '',
                    '',
                    '',
                ], ';', '"', '');
            }
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        Response::download($csv, 'Artikel-Rentabilitaet-' . $report->from->format('Y-m-d') . '-' . $report->to->format('Y-m-d') . '.csv', 'text/csv; charset=UTF-8');
    }

    public static function recommendation(ArticleProfitability $row): string
    {
        if ($row->buyCandidate) {
            return 'Kaufkandidat: ' . $row->buyReason;
        }

        return $row->sellCandidate ? 'Verkaufskandidat' : '';
    }

    /** @return array{0: ArticleProfitabilityReport, 1: array{from: string, to: string, filter: string, category: string, search: string}} */
    private function build(Request $request): array
    {
        $from = self::date($request->query('von'));
        $to = self::date($request->query('bis'));
        if ($from !== null && $to !== null && $from->diff($to)->days > 3660) {
            $to = $from->modify('+10 years -1 day');
        }
        $report = $this->queries->ask(new GetArticleProfitability($from, $to));
        $filter = (string) ($request->query('filter') ?? 'alle');

        return [$report, [
            'from' => $report->from->format('Y-m-d'),
            'to' => $report->to->format('Y-m-d'),
            'filter' => array_key_exists($filter, ArticleProfitabilityReport::FILTERS) ? $filter : 'alle',
            'category' => trim((string) ($request->query('kategorie') ?? '')),
            'search' => trim((string) ($request->query('q') ?? '')),
        ]];
    }

    private static function date(?string $value): ?DateTimeImmutable
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
