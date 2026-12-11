<?php

declare(strict_types=1);

namespace App\Application\Costing\Profitability;

interface ProfitabilityDataReadModelInterface
{
    /**
     * All data the profitability report needs; with $articleId only what
     * concerns that article (its units, rentals, and the invoices that
     * contain it directly or as part of a bundle).
     */
    public function load(?string $articleId = null): ProfitabilityData;
}
