<?php

declare(strict_types=1);

namespace App\Domain\Inquiry;

/** Processing status of an inquiry (Migration 206). */
enum InquiryStatus: string
{
    case New = 'new';
    case InProgress = 'in_progress';
    case OfferCreated = 'offer_created';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Neu',
            self::InProgress => 'In Bearbeitung',
            self::OfferCreated => 'Angebot erstellt',
            self::Declined => 'Abgelehnt',
        };
    }
}
