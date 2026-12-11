<?php

declare(strict_types=1);

namespace App\Application\Costing\Profitability;

use App\Domain\Costing\CostingSettings;
use DateTimeImmutable;

/**
 * Article profitability (Berichte › Artikel-Rentabilität):
 *
 * - Revenue (all time, for the amortisation): rental positions of sent/paid
 *   standard invoices, split by InvoiceRevenueAllocator. The share of
 *   subrented units is excluded. Within an article the amount is split onto
 *   the units issued for the event, otherwise onto the units active on the
 *   invoice date.
 * - Repair costs: RMA receipts (net = gross / 1.19, gross for small
 *   businesses), own repair hours × internal hourly rate, kulanz/internal
 *   damages that did not lead to an RMA.
 * - Utilisation (period): rented unit days / available unit days. A unit is
 *   available from its acquisition until its retirement or sale; RMA days
 *   are shown, not subtracted. Rented = issue to return (still out: today);
 *   events whose units were never issued count with their planned quantity.
 * - Sell candidate below the sell threshold, buy candidate above the buy
 *   threshold or if buying would have paid for itself within the payback
 *   period of the subrental costs.
 */
final class ArticleProfitabilityCalculator
{
    private const NET_DIVISOR = 1.19;
    private const DAYS_PER_MONTH = 30.4375;

    public static function calculate(ProfitabilityData $data, CostingSettings $settings, DateTimeImmutable $from, DateTimeImmutable $to, DateTimeImmutable $today): ArticleProfitabilityReport
    {
        $todayDay = self::day($today->format('Y-m-d'));
        $fromDay = self::day($from->format('Y-m-d'));
        $toDay = min(self::day($to->format('Y-m-d')), $todayDay);
        $last12From = self::day($today->modify('-12 months')->format('Y-m-d'));

        $unitsByArticle = [];
        foreach ($data->units as $unitId => $unit) {
            $unitsByArticle[$unit['articleId']][] = (string) $unitId;
        }

        // --- revenue ---------------------------------------------------
        $unitRevenue = [];
        $unitRevenue12 = [];
        $articleRevenue = [];
        $articleRevenue12 = [];
        foreach ($data->invoices as $invoice) {
            $rental = $invoice['rentalId'] !== null ? ($data->rentals[$invoice['rentalId']] ?? null) : null;
            $recent = self::day($invoice['date']) >= $last12From;
            foreach (InvoiceRevenueAllocator::articleAmounts($invoice, $data->articles, $data->bundleComponents) as $articleId => $share) {
                $articleId = (string) $articleId;
                $subrented = $rental['subrented'][$articleId] ?? 0;
                $amount = $share['quantity'] > 0 ? $share['amount'] * max(0, $share['quantity'] - $subrented) / $share['quantity'] : $share['amount'];
                if ($amount == 0.0) {
                    continue;
                }
                $targets = self::revenueUnits($articleId, $invoice['date'], $rental, $data->units, $unitsByArticle[$articleId] ?? []);
                if ($targets === []) {
                    $articleRevenue[$articleId] = ($articleRevenue[$articleId] ?? 0.0) + $amount;
                    if ($recent) {
                        $articleRevenue12[$articleId] = ($articleRevenue12[$articleId] ?? 0.0) + $amount;
                    }
                    continue;
                }
                $each = $amount / count($targets);
                foreach ($targets as $unitId) {
                    $unitRevenue[$unitId] = ($unitRevenue[$unitId] ?? 0.0) + $each;
                    if ($recent) {
                        $unitRevenue12[$unitId] = ($unitRevenue12[$unitId] ?? 0.0) + $each;
                    }
                }
            }
        }

        // --- repair costs ----------------------------------------------
        $hourlyRate = $settings->hourlyRate();
        $missingRate = false;
        $unitRepairs = [];
        $articleRepairs = [];
        foreach ($data->rmaReceipts as $receipt) {
            $unitRepairs[$receipt['unitId']] = ($unitRepairs[$receipt['unitId']] ?? 0.0) + ($data->smallBusiness ? $receipt['gross'] : $receipt['gross'] / self::NET_DIVISOR);
        }
        foreach ($data->ownRepairHours as $repair) {
            if ($hourlyRate === null) {
                $missingRate = $missingRate || $repair['hours'] > 0;
                continue;
            }
            $unitRepairs[$repair['unitId']] = ($unitRepairs[$repair['unitId']] ?? 0.0) + $repair['hours'] * $hourlyRate;
        }
        foreach ($data->damages as $damage) {
            if ($damage['unitId'] !== null && isset($data->units[$damage['unitId']])) {
                $unitRepairs[$damage['unitId']] = ($unitRepairs[$damage['unitId']] ?? 0.0) + $damage['amount'];
            } else {
                $articleRepairs[$damage['articleId']] = ($articleRepairs[$damage['articleId']] ?? 0.0) + $damage['amount'];
            }
        }

        // --- usage ------------------------------------------------------
        $unitIntervals = [];
        $unitRentals = [];
        $unitLast = [];
        $articleRentals = [];
        $articleLast = [];
        $plannedDays = [];
        foreach ($data->rentals as $rentalId => $rental) {
            $issuedArticles = [];
            foreach ($rental['issued'] as $issue) {
                $issuedArticles[$issue['articleId']] = true;
                $start = self::day($issue['from']);
                $end = $issue['until'] !== null ? self::day($issue['until']) : $todayDay;
                $end = min($end, $todayDay);
                if ($start > $todayDay) {
                    continue;
                }
                $unitIntervals[$issue['unitId']][] = [$start, max($start, $end)];
                $unitLast[$issue['unitId']] = max($unitLast[$issue['unitId']] ?? 0, max($start, $end));
                $articleLast[$issue['articleId']] = max($articleLast[$issue['articleId']] ?? 0, max($start, $end));
                if ($start <= $toDay && max($start, $end) >= $fromDay) {
                    $unitRentals[$issue['unitId']][(string) $rentalId] = true;
                    $articleRentals[$issue['articleId']][(string) $rentalId] = true;
                }
            }
            $start = self::day($rental['start']);
            $end = min(self::day($rental['end']), $todayDay);
            if ($start > $todayDay) {
                continue;
            }
            foreach ($rental['planned'] as $articleId => $quantity) {
                $articleId = (string) $articleId;
                $own = max(0, $quantity - ($rental['subrented'][$articleId] ?? 0));
                if (isset($issuedArticles[$articleId]) || $own === 0) {
                    continue;
                }
                $articleLast[$articleId] = max($articleLast[$articleId] ?? 0, $end);
                $days = self::overlap($start, $end, $fromDay, $toDay);
                if ($days > 0) {
                    $plannedDays[$articleId] = ($plannedDays[$articleId] ?? 0) + $days * $own;
                    $articleRentals[$articleId][(string) $rentalId] = true;
                }
            }
        }
        $rmaIntervals = [];
        foreach ($data->rmaPeriods as $rma) {
            $rmaIntervals[$rma['unitId']][] = [self::day($rma['from']), $rma['until'] !== null ? self::day($rma['until']) : $todayDay];
        }

        $subrentalCost = [];
        foreach ($data->subrentalCosts as $cost) {
            $day = self::day($cost['from']);
            if ($day >= $fromDay && $day <= self::day($to->format('Y-m-d'))) {
                $subrentalCost[$cost['articleId']] = ($subrentalCost[$cost['articleId']] ?? 0.0) + $cost['cost'];
            }
        }
        $periodMonths = max(1, self::day($to->format('Y-m-d')) - $fromDay + 1) / self::DAYS_PER_MONTH;

        // --- rows -------------------------------------------------------
        $sell = (float) $settings->sellThresholdPercent / 100;
        $buy = (float) $settings->buyThresholdPercent / 100;
        $rows = [];
        foreach ($data->articles as $articleId => $article) {
            $articleId = (string) $articleId;
            if ($article['isBundle']) {
                continue;
            }
            $units = [];
            foreach ($unitsByArticle[$articleId] ?? [] as $unitId) {
                $unit = $data->units[$unitId];
                $availableFrom = max($fromDay, self::day($unit['acquiredOn']));
                $leftOn = self::leftOn($unit);
                $availableTo = $leftOn !== null ? min($toDay, self::day($leftOn) - 1) : $toDay;
                $rented = self::mergedDays($unitIntervals[$unitId] ?? [], $availableFrom, $availableTo);
                $units[] = new UnitProfitability(
                    $unitId,
                    $unit['number'],
                    $unit['purchasePrice'],
                    $unit['soldOn'] !== null ? UnitProfitability::STATUS_SOLD : ($unit['retiredOn'] !== null ? UnitProfitability::STATUS_RETIRED : UnitProfitability::STATUS_ACTIVE),
                    $unit['soldOn'] ?? $unit['retiredOn'],
                    round($unitRevenue[$unitId] ?? 0.0, 2),
                    round($unitRevenue12[$unitId] ?? 0.0, 2),
                    $unit['saleProceeds'],
                    round($unitRepairs[$unitId] ?? 0.0, 2),
                    max(0, $availableTo - $availableFrom + 1),
                    $rented,
                    self::mergedDays($rmaIntervals[$unitId] ?? [], $fromDay, $toDay),
                    count($unitRentals[$unitId] ?? []),
                    isset($unitLast[$unitId]) ? self::date($unitLast[$unitId]) : null,
                );
            }
            usort($units, static fn (UnitProfitability $a, UnitProfitability $b) => [$b->isActive(), $a->number] <=> [$a->isActive(), $b->number]);

            $revenue = $articleRevenue[$articleId] ?? 0.0;
            $cost = $subrentalCost[$articleId] ?? 0.0;
            if ($units === [] && $revenue == 0.0 && $cost == 0.0) {
                continue;
            }

            $price = $article['purchasePrice'];
            if ($price === null) {
                $prices = array_values(array_filter(array_map(static fn (UnitProfitability $u) => $u->purchasePrice, $units), static fn (?float $p) => $p !== null));
                $price = $prices !== [] ? array_sum($prices) / count($prices) : null;
            }
            $payback = $cost > 0 && $price !== null && $price > 0 ? $price / ($cost / $periodMonths) : null;

            $row = new ArticleProfitability(
                $articleId,
                $article['name'],
                $article['category'],
                $article['active'],
                $units,
                round($revenue, 2),
                round($articleRevenue12[$articleId] ?? 0.0, 2),
                round($articleRepairs[$articleId] ?? 0.0, 2),
                $plannedDays[$articleId] ?? 0,
                count($articleRentals[$articleId] ?? []),
                isset($articleLast[$articleId]) ? self::date($articleLast[$articleId]) : null,
                round($cost, 2),
                $payback,
                false,
                false,
                null,
            );
            $utilisation = $row->utilisation();
            $sellCandidate = $row->activeUnitCount() > 0 && $utilisation !== null && $utilisation < $sell;
            $buyReason = null;
            if ($utilisation !== null && $utilisation > $buy) {
                $buyReason = 'Auslastung über ' . self::percent($buy);
            } elseif ($payback !== null && $payback <= $settings->buyPaybackMonths) {
                $buyReason = 'Kauf hätte sich nach ' . max(1, (int) ceil($payback)) . ' Monaten amortisiert';
            }
            $rows[] = $buyReason === null && !$sellCandidate ? $row : new ArticleProfitability(
                $row->articleId,
                $row->name,
                $row->category,
                $row->active,
                $row->units,
                $row->unassignedRevenue,
                $row->unassignedRevenueLast12Months,
                $row->articleRepairCosts,
                $row->plannedRentedDays,
                $row->rentals,
                $row->lastRentalOn,
                $row->subrentalCost,
                $row->subrentalPaybackMonths,
                $sellCandidate && $buyReason === null,
                $buyReason !== null,
                $buyReason,
            );
        }
        usort($rows, static fn (ArticleProfitability $a, ArticleProfitability $b) => strcasecmp($a->name, $b->name));

        return new ArticleProfitabilityReport(
            $from,
            $to,
            $today,
            $rows,
            (float) $settings->sellThresholdPercent,
            (float) $settings->buyThresholdPercent,
            $settings->buyPaybackMonths,
            $missingRate,
        );
    }

    /**
     * Units an invoice amount of an article is split onto: the units issued
     * for the event, else those active on the invoice date, else all units.
     *
     * @param array{issued: list<array{unitId: string, articleId: string, from: string, until: ?string}>}|null $rental
     * @param array<string, array{acquiredOn: string, retiredOn: ?string, soldOn: ?string}> $units
     * @param string[] $articleUnits
     *
     * @return string[]
     */
    private static function revenueUnits(string $articleId, string $date, ?array $rental, array $units, array $articleUnits): array
    {
        if ($rental !== null) {
            $issued = [];
            foreach ($rental['issued'] as $issue) {
                if ($issue['articleId'] === $articleId && isset($units[$issue['unitId']])) {
                    $issued[$issue['unitId']] = true;
                }
            }
            if ($issued !== []) {
                return array_map('strval', array_keys($issued));
            }
        }
        $active = array_values(array_filter($articleUnits, static function (string $unitId) use ($units, $date): bool {
            $left = self::leftOn($units[$unitId]);

            return $units[$unitId]['acquiredOn'] <= $date && ($left === null || $left > $date);
        }));

        return $active !== [] ? $active : $articleUnits;
    }

    /** @param array{retiredOn: ?string, soldOn: ?string} $unit */
    private static function leftOn(array $unit): ?string
    {
        $dates = array_filter([$unit['retiredOn'], $unit['soldOn']], static fn (?string $d) => $d !== null);

        return $dates !== [] ? min($dates) : null;
    }

    /**
     * Number of distinct days covered by the intervals within [from, to].
     *
     * @param list<array{0: int, 1: int}> $intervals
     */
    private static function mergedDays(array $intervals, int $from, int $to): int
    {
        if ($from > $to || $intervals === []) {
            return 0;
        }
        $clipped = [];
        foreach ($intervals as [$start, $end]) {
            $start = max($start, $from);
            $end = min($end, $to);
            if ($start <= $end) {
                $clipped[] = [$start, $end];
            }
        }
        usort($clipped, static fn (array $a, array $b) => $a[0] <=> $b[0]);
        $days = 0;
        $currentEnd = PHP_INT_MIN;
        foreach ($clipped as [$start, $end]) {
            if ($start > $currentEnd) {
                $days += $end - $start + 1;
                $currentEnd = $end;
            } elseif ($end > $currentEnd) {
                $days += $end - $currentEnd;
                $currentEnd = $end;
            }
        }

        return $days;
    }

    private static function overlap(int $start, int $end, int $from, int $to): int
    {
        return max(0, min($end, $to) - max($start, $from) + 1);
    }

    private static function day(string $date): int
    {
        return intdiv((int) (new DateTimeImmutable(substr($date, 0, 10) . ' 00:00:00', new \DateTimeZone('UTC')))->getTimestamp(), 86400);
    }

    private static function date(int $day): string
    {
        return gmdate('Y-m-d', $day * 86400);
    }

    private static function percent(float $fraction): string
    {
        return rtrim(rtrim(number_format($fraction * 100, 1, ',', ''), '0'), ',') . ' %';
    }
}
