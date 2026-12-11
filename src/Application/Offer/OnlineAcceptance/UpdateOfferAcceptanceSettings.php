<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Application\Command\CommandInterface;

final class UpdateOfferAcceptanceSettings implements CommandInterface
{
    public function __construct(
        public readonly bool $defaultOnlineAcceptanceEnabled,
        public readonly ?string $notificationEmail,
        public readonly bool $pdfQrCodeEnabled = true,
    ) {
    }
}
