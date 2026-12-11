<?php

declare(strict_types=1);

namespace App\Application\Inquiry;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Inquiry\InquiryRepositoryInterface;
use App\Domain\Inquiry\InquiryStatus;

final class ChangeInquiryStatusHandler implements CommandHandlerInterface
{
    public function __construct(private readonly InquiryRepositoryInterface $inquiries)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof ChangeInquiryStatus);

        $inquiry = $this->inquiries->findById($command->inquiryId);
        if ($inquiry === null) {
            throw new NotFoundException('Die Anfrage wurde nicht gefunden.');
        }
        // "Angebot erstellt" is only set by CreateOfferFromInquiry, together with the offer.
        if ($command->status === InquiryStatus::OfferCreated && $inquiry->offerId === null) {
            throw new ValidationException(['status' => 'Der Status „Angebot erstellt“ wird beim Erstellen des Angebots gesetzt.']);
        }

        $inquiry->status = $command->status;
        $this->inquiries->save($inquiry);

        return null;
    }
}
