<?php

declare(strict_types=1);

namespace App\Application\Inquiry;

use App\Application\Command\CommandBus;
use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Offer\Command\CreateOffer;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Inquiry\InquiryRepositoryInterface;
use App\Domain\Inquiry\InquiryStatus;

/**
 * Creates a draft offer from an inquiry (Migration 206): customer (created
 * from the contact data if none is assigned yet), period, location and the
 * requested articles at their current daily price. The inquiry is then
 * marked "Angebot erstellt" and linked with the offer.
 */
final class CreateOfferFromInquiryHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly InquiryRepositoryInterface $inquiries,
        private readonly ArticleRepositoryInterface $articles,
        private readonly CommandBus $commands,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof CreateOfferFromInquiry);

        $inquiry = $this->inquiries->findById($command->inquiryId);
        if ($inquiry === null) {
            throw new NotFoundException('Die Anfrage wurde nicht gefunden.');
        }
        if ($inquiry->offerId !== null) {
            throw new ConflictException('Für diese Anfrage wurde bereits ein Angebot erstellt.');
        }

        $customerId = $inquiry->customerId
            ?? (string) $this->commands->dispatch(new AssignInquiryCustomer($inquiry->id, null));

        $items = [];
        foreach ($this->inquiries->findItems($inquiry->id) as $index => $item) {
            $article = $item->articleId !== null ? $this->articles->findById($item->articleId) : null;
            if ($article === null) {
                continue;
            }
            $items[] = [
                'article_id' => $article->id,
                'quantity' => (string) $item->quantity,
                'unit_price' => $article->dailyRentalPrice ?? '0.00',
                'line_note' => '',
                'sort_order' => (string) $index,
            ];
        }

        $offerId = (string) $this->commands->dispatch(new CreateOffer(
            customerId: $customerId,
            startDate: $inquiry->startDate?->format('Y-m-d') ?? '',
            endDate: $inquiry->endDate?->format('Y-m-d') ?? '',
            eventLocation: (string) $inquiry->eventLocation,
            validUntil: '',
            note: '',
            items: $items,
        ));

        $inquiry = $this->inquiries->findById($inquiry->id) ?? $inquiry;
        $inquiry->offerId = $offerId;
        $inquiry->status = InquiryStatus::OfferCreated;
        $this->inquiries->save($inquiry);

        return $offerId;
    }
}
