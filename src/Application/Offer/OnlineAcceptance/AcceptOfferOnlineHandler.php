<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Offer\Command\ConvertOfferToRental;
use App\Application\Offer\Query\GetOffer;
use App\Application\Offer\Query\GetOfferHandler;
use App\Application\OrderConfirmation\Command\CreateOrderConfirmationFromOffer;
use App\Application\Settings\RentalTermsVersioning;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Offer\OfferAcceptanceTokenRepositoryInterface;
use App\Domain\Offer\OfferCustomerResponse;
use App\Domain\Offer\OfferCustomerResponseKind;
use App\Domain\Offer\OfferCustomerResponseRepositoryInterface;
use App\Domain\Offer\OfferRepositoryInterface;
use App\Domain\Offer\OfferStatus;
use App\Domain\OrderConfirmation\OrderConfirmationRepositoryInterface;
use App\Domain\OrderConfirmation\OrderConfirmationStatus;
use App\Domain\Settings\LegalSettingsRepositoryInterface;
use App\Shared\Uuid;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Online acceptance of an offer (Migration 205). In ONE transaction:
 *  1. a confirmed order confirmation is created from the offer (or an
 *     existing, not cancelled one of this offer is confirmed),
 *  2. the event (rental) is created via ConvertOfferToRental, unless the
 *     offer was already converted or is linked to an existing event,
 *  3. the offer is marked as accepted,
 *  4. the acceptance is stored as evidence (name, terms version, IP address,
 *     user agent, snapshot of the offer).
 * If any step fails nothing is stored. Mails are sent after the commit.
 */
final class AcceptOfferOnlineHandler implements CommandHandlerInterface
{
    private const MAX_NAME_LENGTH = 255;

    public function __construct(
        private readonly OfferAcceptanceTokenRepositoryInterface $tokens,
        private readonly OfferRepositoryInterface $offers,
        private readonly GetOfferHandler $getOffer,
        private readonly OfferCustomerResponseRepositoryInterface $responses,
        private readonly LegalSettingsRepositoryInterface $legalSettings,
        private readonly RentalTermsVersioning $termsVersioning,
        private readonly OrderConfirmationRepositoryInterface $orderConfirmations,
        // CreateOrderConfirmationFromOfferHandler / ConvertOfferToRentalHandler
        private readonly CommandHandlerInterface $createOrderConfirmation,
        private readonly CommandHandlerInterface $convertToRental,
        private readonly PDO $pdo,
        private readonly ?OfferResponseNotifierInterface $notifier = null,
    ) {
    }

    public function handle(CommandInterface $command): OfferCustomerResponse
    {
        assert($command instanceof AcceptOfferOnline);

        $token = $this->tokens->findByToken($command->token);
        $offer = $token !== null ? $this->offers->findById($token->offerId) : null;
        if ($offer === null) {
            throw new NotFoundException('Dieses Angebot wurde nicht gefunden.');
        }

        $blocked = OfferAcceptanceEligibility::blockedReason($offer);
        if ($blocked !== null) {
            throw new ConflictException($blocked);
        }

        $errors = [];
        $signerName = trim($command->signerName);
        if ($signerName === '') {
            $errors['signer_name'] = 'Bitte geben Sie Ihren Namen ein.';
        } elseif (mb_strlen($signerName) > self::MAX_NAME_LENGTH) {
            $errors['signer_name'] = 'Der Name ist zu lang.';
        }

        $termsVersion = $this->termsVersioning->record($this->legalSettings->get()->rentalTermsMarkdown);
        if ($termsVersion !== null) {
            if ($command->termsVersionId !== $termsVersion->id) {
                $errors['terms'] = 'Die Vermietbedingungen wurden zwischenzeitlich geändert. Bitte lesen und bestätigen Sie die aktuelle Fassung.';
            } elseif (!$command->termsAccepted) {
                $errors['terms'] = 'Bitte bestätigen Sie die Vermietbedingungen.';
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $snapshot = OfferSnapshot::fromDetail($this->getOffer->handle(new GetOffer($offer->id)));
        $now = new DateTimeImmutable();

        $this->pdo->beginTransaction();

        try {
            $orderConfirmationId = $this->confirmOrderConfirmation($offer->id);

            $rentalId = $offer->convertedRentalId ?? $offer->sourceRentalId;
            if ($rentalId === null) {
                $rentalId = $this->convertToRental->handle(new ConvertOfferToRental($offer->id));
            }

            // Reload: ConvertOfferToRental stored convertedRentalId on the offer.
            $offer = $this->offers->findById($offer->id) ?? $offer;
            $offer->status = OfferStatus::Accepted;
            $offer->updatedAt = $now;
            $this->offers->save($offer);

            $response = new OfferCustomerResponse(
                id: Uuid::v4(),
                offerId: $offer->id,
                kind: OfferCustomerResponseKind::Accepted,
                signerName: $signerName,
                message: null,
                termsVersionId: $termsVersion?->id,
                offerSnapshot: $snapshot,
                orderConfirmationId: $orderConfirmationId,
                rentalId: $rentalId,
                ipAddress: self::limit($command->ipAddress, 45),
                userAgent: self::limit($command->userAgent, 500),
                createdAt: $now,
            );
            $this->responses->add($response);

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }

        $this->notifier?->notify($response, $command->token, $command->customerCopyAddress);

        return $response;
    }

    private function confirmOrderConfirmation(string $offerId): string
    {
        foreach ($this->orderConfirmations->findBySourceOfferId($offerId) as $existing) {
            if ($existing->status !== OrderConfirmationStatus::Cancelled) {
                $existing->status = OrderConfirmationStatus::Confirmed;
                $existing->updatedAt = new DateTimeImmutable();
                $this->orderConfirmations->save($existing);

                return $existing->id;
            }
        }

        return $this->createOrderConfirmation->handle(new CreateOrderConfirmationFromOffer($offerId, OrderConfirmationStatus::Confirmed));
    }

    private static function limit(?string $value, int $length): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $length);
    }
}
