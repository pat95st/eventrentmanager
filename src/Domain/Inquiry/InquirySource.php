<?php

declare(strict_types=1);

namespace App\Domain\Inquiry;

enum InquirySource: string
{
    // Signed-in customer in the customer portal
    case Portal = 'portal';
    // Public inquiry form without sign-in (new customers)
    case Public = 'public';

    public function label(): string
    {
        return match ($this) {
            self::Portal => 'Kundenportal',
            self::Public => 'Anfrageformular',
        };
    }
}
