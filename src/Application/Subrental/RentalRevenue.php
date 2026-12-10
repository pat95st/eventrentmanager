<?php

declare(strict_types=1);

namespace App\Application\Subrental;

/**
 * Net revenue of an event for its calculation: sum of the invoices
 * (minus issued invoice corrections) as long as there are any, otherwise
 * the accepted (or latest open) offer.
 */
final class RentalRevenue
{
    public const SOURCE_INVOICES = 'invoices';
    public const SOURCE_OFFER = 'offer';
    public const SOURCE_NONE = 'none';

    /** @param list<array{label: string, amount: float, href: ?string}> $documents */
    public function __construct(
        public readonly float $net,
        public readonly string $source,
        public readonly array $documents = [],
    ) {
    }

    public static function none(): self
    {
        return new self(0.0, self::SOURCE_NONE);
    }
}
