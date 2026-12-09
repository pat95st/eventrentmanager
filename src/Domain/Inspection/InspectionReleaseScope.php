<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

/** How long an administrator's release of a blocked unit lasts. */
enum InspectionReleaseScope: string
{
    case Rental = 'rental';
    case UntilDate = 'until_date';
    case UntilNextInspection = 'until_next_inspection';

    public function label(): string
    {
        return match ($this) {
            self::Rental => 'Nur für diese Vermietung',
            self::UntilDate => 'Bis zu einem Datum',
            self::UntilNextInspection => 'Bis zur nächsten Prüfung',
        };
    }

    /** @return InspectionReleaseScope[] */
    public static function all(): array
    {
        return [self::Rental, self::UntilDate, self::UntilNextInspection];
    }
}
