<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Domain\Offer\OfferAcceptanceToken;
use App\Domain\Offer\OfferAcceptanceTokenRepositoryInterface;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Issues the token of the public offer link (Migration 205), analogous to
 * RentalCustomerChecklistTokenIssuer: an existing token is reused unless
 * $forceNew is set ("regenerate link"), which invalidates the old link.
 */
final class OfferAcceptanceTokenIssuer
{
    private const TOKEN_BYTES = 32;

    public function __construct(private readonly OfferAcceptanceTokenRepositoryInterface $tokens)
    {
    }

    public function issue(string $offerId, bool $forceNew = false): string
    {
        if (!$forceNew) {
            $existing = $this->tokens->findByOfferId($offerId);
            if ($existing !== null) {
                return $existing->token;
            }
        }

        $token = new OfferAcceptanceToken(
            id: Uuid::v4(),
            offerId: $offerId,
            token: bin2hex(random_bytes(self::TOKEN_BYTES)),
            createdAt: new DateTimeImmutable(),
        );
        $this->tokens->save($token);

        return $token->token;
    }

    public function existing(string $offerId): ?string
    {
        return $this->tokens->findByOfferId($offerId)?->token;
    }
}
