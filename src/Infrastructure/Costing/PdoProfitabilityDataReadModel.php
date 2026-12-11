<?php

declare(strict_types=1);

namespace App\Infrastructure\Costing;

use App\Application\Costing\Profitability\ProfitabilityData;
use App\Application\Costing\Profitability\ProfitabilityDataReadModelInterface;
use PDO;

/**
 * Raw data of the article profitability report from MariaDB (migration 204).
 * Invoices: sent/paid standard invoices with their issued corrections; the
 * event of an invoice is its source rental or the rental of its source offer
 * (as in PdoRentalRevenueReadModel).
 */
final class PdoProfitabilityDataReadModel implements ProfitabilityDataReadModelInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function load(?string $articleId = null): ProfitabilityData
    {
        // Article filter: the article itself plus the bundles containing it
        // (their invoice positions are split onto the components).
        $filter = null;
        if ($articleId !== null) {
            $filter = array_values(array_unique(array_merge(
                [$articleId],
                array_map('strval', $this->column('SELECT bundle_article_id FROM article_bundle_components WHERE component_article_id = ?', [$articleId])),
            )));
        }

        $articles = $this->articles($filter);
        $bundleComponents = [];
        foreach ($this->rows('SELECT bundle_article_id, component_article_id, quantity FROM article_bundle_components' . $this->in('bundle_article_id', $filter, $params), $params) as $row) {
            $bundleComponents[(string) $row['bundle_article_id']][(string) $row['component_article_id']] = (int) $row['quantity'];
        }
        if ($filter !== null) {
            // Components of the bundles need their prices for the weighting.
            $componentIds = [];
            foreach ($bundleComponents as $components) {
                $componentIds = array_merge($componentIds, array_keys($components));
            }
            $articles += $this->articles(array_values(array_diff(array_map('strval', $componentIds), array_keys($articles))) ?: null, true);
        }

        $unitFilter = $articleId !== null ? [$articleId] : null;
        $units = $this->units($unitFilter);
        $invoices = $this->invoices($filter);
        $rentals = $this->rentals($unitFilter, $invoices);
        $unitIds = array_map('strval', array_keys($units));

        return new ProfitabilityData(
            articles: $articles,
            units: $units,
            bundleComponents: $bundleComponents,
            invoices: $invoices,
            rentals: $rentals,
            rmaPeriods: array_map(static fn (array $row) => [
                'unitId' => (string) $row['inventory_number_id'],
                'from' => (string) $row['from_date'],
                'until' => $row['returned_at'] !== null ? (string) $row['returned_at'] : null,
            ], $this->unitRows('SELECT inventory_number_id, COALESCE(sent_at, DATE(created_at)) AS from_date, returned_at FROM rmas', $unitIds, $articleId)),
            rmaReceipts: array_map(static fn (array $row) => [
                'unitId' => (string) $row['inventory_number_id'],
                'gross' => (float) $row['gross'],
            ], $this->unitRows(
                'SELECT r.inventory_number_id, rc.amount / x.links AS gross
                 FROM rma_receipts rr
                 JOIN rmas r ON r.id = rr.rma_id
                 JOIN receipts rc ON rc.id = rr.receipt_id
                 JOIN (SELECT receipt_id, COUNT(*) AS links FROM rma_receipts GROUP BY receipt_id) x ON x.receipt_id = rr.receipt_id',
                $unitIds,
                $articleId,
                'r.inventory_number_id',
            )),
            ownRepairHours: array_map(static fn (array $row) => [
                'unitId' => (string) $row['inventory_number_id'],
                'hours' => (float) $row['worked_hours'],
            ], $this->unitRows("SELECT inventory_number_id, worked_hours FROM rmas WHERE kind = 'eigenreparatur' AND worked_hours > 0", $unitIds, $articleId, 'inventory_number_id', 'AND')),
            damages: $this->damages($articleId),
            subrentalCosts: $this->subrentalCosts($unitFilter),
            smallBusiness: (bool) ($this->pdo->query('SELECT is_small_business FROM invoice_settings WHERE id = 1')->fetchColumn() ?: false),
        );
    }

    /**
     * @param string[]|null $ids
     *
     * @return array<string, array{name: string, category: ?string, purchasePrice: ?float, dailyPrice: ?float, active: bool, isBundle: bool}>
     */
    private function articles(?array $ids, bool $onlyIds = false): array
    {
        if ($onlyIds && $ids === null) {
            return [];
        }
        $result = [];
        $rows = $this->rows(
            'SELECT a.id, a.name, m.name AS manufacturer, COALESCE(m.is_generic, 0) AS is_generic, c.name AS category,
                    a.purchase_price, a.daily_rental_price, a.is_active, a.is_bundle
             FROM articles a
             LEFT JOIN manufacturers m ON m.id = a.manufacturer_id
             LEFT JOIN categories c ON c.id = a.category_id' . $this->in('a.id', $ids, $params),
            $params,
        );
        foreach ($rows as $row) {
            $name = (string) $row['name'];
            if ($row['manufacturer'] !== null && !(bool) $row['is_generic']) {
                $name = trim($row['manufacturer'] . ' ' . $name);
            }
            $result[(string) $row['id']] = [
                'name' => $name,
                'category' => $row['category'] !== null ? (string) $row['category'] : null,
                'purchasePrice' => $row['purchase_price'] !== null ? (float) $row['purchase_price'] : null,
                'dailyPrice' => $row['daily_rental_price'] !== null ? (float) $row['daily_rental_price'] : null,
                'active' => (bool) $row['is_active'],
                'isBundle' => (bool) $row['is_bundle'],
            ];
        }

        return $result;
    }

    /**
     * @param string[]|null $articleIds
     *
     * @return array<string, array{articleId: string, number: string, purchasePrice: ?float, acquiredOn: string, retiredOn: ?string, soldOn: ?string, saleProceeds: float}>
     */
    private function units(?array $articleIds): array
    {
        $result = [];
        $rows = $this->rows(
            'SELECT n.id, n.article_id, n.number, COALESCE(n.purchase_price, a.purchase_price) AS price,
                    COALESCE(n.acquisition_date, DATE(n.created_at)) AS acquired_on, n.retired_at,
                    DATE(s.sold_at) AS sold_on, s.sale_price
             FROM inventory_numbers n
             JOIN articles a ON a.id = n.article_id
             LEFT JOIN sales s ON s.inventory_number_id = n.id' . $this->in('n.article_id', $articleIds, $params),
            $params,
        );
        foreach ($rows as $row) {
            $result[(string) $row['id']] = [
                'articleId' => (string) $row['article_id'],
                'number' => (string) $row['number'],
                'purchasePrice' => $row['price'] !== null ? (float) $row['price'] : null,
                'acquiredOn' => (string) $row['acquired_on'],
                'retiredOn' => $row['retired_at'] !== null ? (string) $row['retired_at'] : null,
                'soldOn' => $row['sold_on'] !== null ? (string) $row['sold_on'] : null,
                'saleProceeds' => $row['sale_price'] !== null ? (float) $row['sale_price'] : 0.0,
            ];
        }

        return $result;
    }

    /**
     * @param string[]|null $articleIds
     *
     * @return list<array{id: string, date: string, rentalId: ?string, lines: list<array{articleId: string, quantity: int, amount: float}>, flatRateAmount: ?float, accessoryPercent: ?string, discountType: ?string, discountValue: ?string, freeTextTotal: float, otherTotal: float, correctionTotal: float}>
     */
    private function invoices(?array $articleIds): array
    {
        $where = "i.kind = 'standard' AND i.status IN ('sent', 'paid')";
        $params = [];
        if ($articleIds !== null) {
            $where .= ' AND i.id IN (SELECT invoice_id FROM invoice_items WHERE article_id IN (' . implode(', ', array_fill(0, count($articleIds), '?')) . '))';
            $params = $articleIds;
        }
        $headers = $this->rows(
            "SELECT i.id, COALESCE(i.invoice_date, DATE(i.created_at)) AS invoice_date,
                    COALESCE(i.source_rental_id, o.converted_rental_id, o.source_rental_id) AS rental_id,
                    i.flat_rate_enabled, i.flat_rate_amount, i.accessory_flat_rate_enabled, i.accessory_flat_rate_percent,
                    i.discount_type, i.discount_value, COALESCE(i.shipping_amount, 0) AS shipping
             FROM invoices i
             LEFT JOIN offers o ON o.id = i.source_offer_id
             WHERE $where",
            $params,
        );
        if ($headers === []) {
            return [];
        }
        $ids = array_map(static fn (array $row) => (string) $row['id'], $headers);
        $in = implode(', ', array_fill(0, count($ids), '?'));

        $lines = [];
        $sales = [];
        foreach ($this->rows("SELECT invoice_id, article_id, quantity, unit_price_per_day, is_rental_item FROM invoice_items WHERE invoice_id IN ($in)", $ids) as $row) {
            $amount = (float) $row['unit_price_per_day'] * (int) $row['quantity'];
            if ((bool) $row['is_rental_item']) {
                $lines[(string) $row['invoice_id']][] = ['articleId' => (string) $row['article_id'], 'quantity' => (int) $row['quantity'], 'amount' => $amount];
            } else {
                $sales[(string) $row['invoice_id']] = ($sales[(string) $row['invoice_id']] ?? 0.0) + $amount;
            }
        }
        $freeText = $this->sums("SELECT invoice_id, SUM(quantity * unit_price) FROM invoice_free_text_items WHERE invoice_id IN ($in) GROUP BY invoice_id", $ids);
        $labor = $this->sums("SELECT invoice_id, SUM(hours * unit_rate_per_hour) FROM invoice_labor_items WHERE invoice_id IN ($in) GROUP BY invoice_id", $ids);
        $travel = $this->sums(
            "SELECT t.invoice_id, SUM(ROUND(l.kilometers * l.rate_per_km, 2))
             FROM document_travel_costs t JOIN document_travel_cost_lines l ON l.travel_cost_id = t.id
             WHERE t.invoice_id IN ($in) GROUP BY t.invoice_id",
            $ids,
        );
        $corrections = $this->sums(
            "SELECT c.invoice_id, SUM(l.quantity * l.unit_price)
             FROM invoice_corrections c JOIN invoice_correction_lines l ON l.correction_id = c.id
             WHERE c.status <> 'draft' AND c.invoice_id IN ($in) GROUP BY c.invoice_id",
            $ids,
        );

        $result = [];
        foreach ($headers as $row) {
            $id = (string) $row['id'];
            $result[] = [
                'id' => $id,
                'date' => (string) $row['invoice_date'],
                'rentalId' => $row['rental_id'] !== null ? (string) $row['rental_id'] : null,
                'lines' => $lines[$id] ?? [],
                'flatRateAmount' => (bool) $row['flat_rate_enabled'] && $row['flat_rate_amount'] !== null ? (float) $row['flat_rate_amount'] : null,
                'accessoryPercent' => (bool) $row['accessory_flat_rate_enabled'] && $row['accessory_flat_rate_percent'] !== null ? (string) $row['accessory_flat_rate_percent'] : null,
                'discountType' => $row['discount_type'] !== null ? (string) $row['discount_type'] : null,
                'discountValue' => $row['discount_value'] !== null ? (string) $row['discount_value'] : null,
                'freeTextTotal' => $freeText[$id] ?? 0.0,
                'otherTotal' => ($sales[$id] ?? 0.0) + ($labor[$id] ?? 0.0) + ($travel[$id] ?? 0.0) + (float) $row['shipping'],
                'correctionTotal' => $corrections[$id] ?? 0.0,
            ];
        }

        return $result;
    }

    /**
     * @param string[]|null $articleIds
     * @param list<array{rentalId: ?string}> $invoices
     *
     * @return array<string, array{start: string, end: string, issued: list<array{unitId: string, articleId: string, from: string, until: ?string}>, planned: array<string, int>, subrented: array<string, int>}>
     */
    private function rentals(?array $articleIds, array $invoices): array
    {
        $issued = $this->rows('SELECT rental_id, inventory_number_id, article_id, DATE(issued_at) AS issued_on, DATE(returned_at) AS returned_on FROM rental_issued_items' . $this->in('article_id', $articleIds, $params), $params);
        $planned = $this->rows('SELECT rental_id, article_id, quantity + tour_extra_quantity AS quantity FROM rental_items' . $this->in('article_id', $articleIds, $params), $params);
        $subrented = $this->rows(
            "SELECT s.rental_id, si.article_id, SUM(si.quantity) AS quantity
             FROM subrental_items si JOIN subrentals s ON s.id = si.subrental_id
             WHERE s.rental_id IS NOT NULL AND si.article_id IS NOT NULL AND s.status NOT IN ('draft', 'cancelled')"
            . ($articleIds !== null ? ' AND si.article_id IN (' . implode(', ', array_fill(0, count($articleIds), '?')) . ')' : '')
            . ' GROUP BY s.rental_id, si.article_id',
            $articleIds ?? [],
        );

        $ids = [];
        foreach ([$issued, $planned, $subrented] as $rows) {
            foreach ($rows as $row) {
                $ids[(string) $row['rental_id']] = true;
            }
        }
        foreach ($invoices as $invoice) {
            if ($invoice['rentalId'] !== null) {
                $ids[$invoice['rentalId']] = true;
            }
        }
        if ($ids === []) {
            return [];
        }

        $rentals = [];
        $keys = array_map('strval', array_keys($ids));
        foreach (array_chunk($keys, 500) as $chunk) {
            foreach ($this->rows('SELECT id, start_date, end_date FROM rentals WHERE id IN (' . implode(', ', array_fill(0, count($chunk), '?')) . ')', $chunk) as $row) {
                $rentals[(string) $row['id']] = ['start' => (string) $row['start_date'], 'end' => (string) $row['end_date'], 'issued' => [], 'planned' => [], 'subrented' => []];
            }
        }
        foreach ($issued as $row) {
            if (isset($rentals[(string) $row['rental_id']])) {
                $rentals[(string) $row['rental_id']]['issued'][] = [
                    'unitId' => (string) $row['inventory_number_id'],
                    'articleId' => (string) $row['article_id'],
                    'from' => (string) $row['issued_on'],
                    'until' => $row['returned_on'] !== null ? (string) $row['returned_on'] : null,
                ];
            }
        }
        foreach ($planned as $row) {
            if (isset($rentals[(string) $row['rental_id']])) {
                $rentals[(string) $row['rental_id']]['planned'][(string) $row['article_id']] = (int) $row['quantity'];
            }
        }
        foreach ($subrented as $row) {
            if (isset($rentals[(string) $row['rental_id']])) {
                $rentals[(string) $row['rental_id']]['subrented'][(string) $row['article_id']] = (int) $row['quantity'];
            }
        }

        return $rentals;
    }

    /** @return list<array{articleId: string, unitId: ?string, amount: float}> */
    private function damages(?string $articleId): array
    {
        $sql = "SELECT COALESCE(d.article_id, n.article_id) AS article_id, d.inventory_number_id, COALESCE(d.final_amount, d.estimated_amount) AS amount
                FROM damages d
                LEFT JOIN inventory_numbers n ON n.id = d.inventory_number_id
                WHERE d.liability IN ('kulanz', 'intern') AND d.status <> 'verworfen' AND d.rma_id IS NULL
                  AND COALESCE(d.final_amount, d.estimated_amount) IS NOT NULL
                  AND COALESCE(d.article_id, n.article_id) IS NOT NULL";
        $params = [];
        if ($articleId !== null) {
            $sql .= ' AND COALESCE(d.article_id, n.article_id) = ?';
            $params[] = $articleId;
        }

        return array_map(static fn (array $row) => [
            'articleId' => (string) $row['article_id'],
            'unitId' => $row['inventory_number_id'] !== null ? (string) $row['inventory_number_id'] : null,
            'amount' => (float) $row['amount'],
        ], $this->rows($sql, $params));
    }

    /**
     * @param string[]|null $articleIds
     *
     * @return list<array{articleId: string, from: string, cost: float}>
     */
    private function subrentalCosts(?array $articleIds): array
    {
        $sql = "SELECT si.article_id, s.rent_from, s.rent_until, si.pricing_mode, si.quantity, si.unit_price
                FROM subrental_items si JOIN subrentals s ON s.id = si.subrental_id
                WHERE si.article_id IS NOT NULL AND s.status NOT IN ('draft', 'cancelled')";
        if ($articleIds !== null) {
            $sql .= ' AND si.article_id IN (' . implode(', ', array_fill(0, count($articleIds), '?')) . ')';
        }
        $result = [];
        foreach ($this->rows($sql, $articleIds ?? []) as $row) {
            $days = (int) (new \DateTimeImmutable((string) $row['rent_from']))->diff(new \DateTimeImmutable((string) $row['rent_until']))->days + 1;
            $factor = $row['pricing_mode'] === 'daily' ? max(1, $days) : 1;
            $result[] = [
                'articleId' => (string) $row['article_id'],
                'from' => (string) $row['rent_from'],
                'cost' => round((int) $row['quantity'] * (float) $row['unit_price'] * $factor, 2),
            ];
        }

        return $result;
    }

    /**
     * Rows of a per-unit table, limited to the given units when loading a
     * single article.
     *
     * @param string[] $unitIds
     *
     * @return list<array<string, mixed>>
     */
    private function unitRows(string $sql, array $unitIds, ?string $articleId, string $column = 'inventory_number_id', string $glue = 'WHERE'): array
    {
        if ($articleId === null) {
            return $this->rows($sql);
        }
        if ($unitIds === []) {
            return [];
        }

        return $this->rows($sql . " $glue $column IN (" . implode(', ', array_fill(0, count($unitIds), '?')) . ')', $unitIds);
    }

    /**
     * " WHERE column IN (?, …)" for a filter, empty without one.
     *
     * @param string[]|null $ids
     * @param list<string>|null $params set to the bound values
     */
    private function in(string $column, ?array $ids, ?array &$params): string
    {
        $params = $ids ?? [];
        if ($ids === null) {
            return '';
        }
        if ($ids === []) {
            return ' WHERE 1 = 0';
        }

        return " WHERE $column IN (" . implode(', ', array_fill(0, count($ids), '?')) . ')';
    }

    /**
     * @param list<string> $params
     *
     * @return array<string, float>
     */
    private function sums(string $sql, array $params): array
    {
        $result = [];
        foreach ($this->rows($sql, $params) as $row) {
            $values = array_values($row);
            $result[(string) $values[0]] = (float) $values[1];
        }

        return $result;
    }

    /**
     * @param list<string> $params
     *
     * @return list<mixed>
     */
    private function column(string $sql, array $params): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * @param list<string> $params
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, array $params = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
