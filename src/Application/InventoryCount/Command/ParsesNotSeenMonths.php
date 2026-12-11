<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Command;

use App\Domain\Exception\ValidationException;

trait ParsesNotSeenMonths
{
    /** Months for "not seen for X months": 1 to 120, null when left blank. */
    private function parseNotSeenMonths(?string $raw): ?int
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^\d{1,3}$/', $raw) !== 1 || (int) $raw < 1 || (int) $raw > 120) {
            throw new ValidationException(['not_seen_months' => 'Bitte eine Anzahl Monate zwischen 1 und 120 angeben.']);
        }

        return (int) $raw;
    }
}
