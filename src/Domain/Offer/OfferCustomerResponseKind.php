<?php

declare(strict_types=1);

namespace App\Domain\Offer;

enum OfferCustomerResponseKind: string
{
    case Accepted = 'accepted';
    case Declined = 'declined';
    case ChangeRequested = 'change_requested';

    public function label(): string
    {
        return match ($this) {
            self::Accepted => 'Angenommen',
            self::Declined => 'Abgelehnt',
            self::ChangeRequested => 'Änderungswunsch',
        };
    }
}
