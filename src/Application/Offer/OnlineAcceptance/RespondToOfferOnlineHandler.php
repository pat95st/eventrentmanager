<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Offer\OfferAcceptanceTokenRepositoryInterface;
use App\Domain\Offer\OfferCustomerResponse;
use App\Domain\Offer\OfferCustomerResponseKind;
use App\Domain\Offer\OfferCustomerResponseRepositoryInterface;
use App\Domain\Offer\OfferRepositoryInterface;
use App\Domain\Offer\OfferStatus;
use App\Shared\Uuid;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Decline (offer becomes "declined", the reason is stored) or change request
 * (stored as a customer message, the offer stays "sent") — Migration 205.
 * Both are reported to the internal notification address.
 */
final class RespondToOfferOnlineHandler implements CommandHandlerInterface
{
    private const MAX_MESSAGE_LENGTH = 5000;

    public function __construct(
        private readonly OfferAcceptanceTokenRepositoryInterface $tokens,
        private readonly OfferRepositoryInterface $offers,
        private readonly OfferCustomerResponseRepositoryInterface $responses,
        private readonly ?OfferResponseNotifierInterface $notifier = null,
    ) {
    }

    public function handle(CommandInterface $command): OfferCustomerResponse
    {
        assert($command instanceof RespondToOfferOnline);

        if ($command->kind === OfferCustomerResponseKind::Accepted) {
            throw new InvalidArgumentException('Use AcceptOfferOnline to accept an offer.');
        }

        $token = $this->tokens->findByToken($command->token);
        $offer = $token !== null ? $this->offers->findById($token->offerId) : null;
        if ($offer === null) {
            throw new NotFoundException('Dieses Angebot wurde nicht gefunden.');
        }

        $blocked = OfferAcceptanceEligibility::blockedReason($offer);
        if ($blocked !== null) {
            throw new ConflictException($blocked);
        }

        $message = trim((string) $command->message);
        if ($command->kind === OfferCustomerResponseKind::ChangeRequested && $message === '') {
            throw new ValidationException(['message' => 'Bitte beschreiben Sie, was wir am Angebot ändern sollen.']);
        }
        if (mb_strlen($message) > self::MAX_MESSAGE_LENGTH) {
            throw new ValidationException(['message' => 'Der Text ist zu lang (maximal ' . self::MAX_MESSAGE_LENGTH . ' Zeichen).']);
        }

        $now = new DateTimeImmutable();
        if ($command->kind === OfferCustomerResponseKind::Declined) {
            $offer->status = OfferStatus::Declined;
            $offer->updatedAt = $now;
            $this->offers->save($offer);
        }

        $response = new OfferCustomerResponse(
            id: Uuid::v4(),
            offerId: $offer->id,
            kind: $command->kind,
            signerName: null,
            message: $message !== '' ? $message : null,
            termsVersionId: null,
            offerSnapshot: null,
            orderConfirmationId: null,
            rentalId: null,
            ipAddress: $command->ipAddress !== null ? mb_substr($command->ipAddress, 0, 45) : null,
            userAgent: $command->userAgent !== null ? mb_substr($command->userAgent, 0, 500) : null,
            createdAt: $now,
        );
        $this->responses->add($response);

        $this->notifier?->notify($response, $command->token);

        return $response;
    }
}
