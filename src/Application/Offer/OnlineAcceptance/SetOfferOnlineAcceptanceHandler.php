<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Offer\OfferRepositoryInterface;
use DateTimeImmutable;

final class SetOfferOnlineAcceptanceHandler implements CommandHandlerInterface
{
    public function __construct(private readonly OfferRepositoryInterface $offers)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof SetOfferOnlineAcceptance);

        $offer = $this->offers->findById($command->offerId);
        if ($offer === null) {
            throw new NotFoundException("Angebot \"{$command->offerId}\" wurde nicht gefunden.");
        }

        $offer->onlineAcceptanceEnabled = $command->enabled;
        $offer->updatedAt = new DateTimeImmutable();
        $this->offers->save($offer);

        return null;
    }
}
