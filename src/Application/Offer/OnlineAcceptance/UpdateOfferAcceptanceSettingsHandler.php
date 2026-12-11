<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Exception\ValidationException;
use App\Domain\Offer\OfferAcceptanceSettings;
use App\Domain\Offer\OfferAcceptanceSettingsRepositoryInterface;

final class UpdateOfferAcceptanceSettingsHandler implements CommandHandlerInterface
{
    public function __construct(private readonly OfferAcceptanceSettingsRepositoryInterface $settings)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof UpdateOfferAcceptanceSettings);

        $email = trim((string) $command->notificationEmail);
        if ($email !== '' && (mb_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            throw new ValidationException(['notificationEmail' => 'Bitte eine gültige E-Mail-Adresse angeben.']);
        }

        $this->settings->save(new OfferAcceptanceSettings(
            defaultOnlineAcceptanceEnabled: $command->defaultOnlineAcceptanceEnabled,
            notificationEmail: $email !== '' ? $email : null,
            pdfQrCodeEnabled: $command->pdfQrCodeEnabled,
        ));

        return null;
    }
}
