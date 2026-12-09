<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

/** Cent conversion for deposit amounts (decimal strings with two places, as stored). */
final class Money
{
    public static function toCents(?string $amount): ?int
    {
        if ($amount === null || trim($amount) === '' || !is_numeric($amount)) {
            return null;
        }

        return (int) round(((float) $amount) * 100);
    }

    public static function fromCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /** "1.234,50 €" */
    public static function format(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.') . ' €';
    }
}
