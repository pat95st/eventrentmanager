<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Offer\OfferAcceptanceToken;
use App\Domain\Offer\OfferAcceptanceTokenRepositoryInterface;
use DateTimeImmutable;
use PDO;

final class MariadbOfferAcceptanceTokenRepository implements OfferAcceptanceTokenRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(OfferAcceptanceToken $token): void
    {
        // Upsert via the UNIQUE constraint on offer_id: "regenerate link"
        // replaces the row of the same offer.
        $this->pdo->prepare(
            'INSERT INTO offer_acceptance_tokens (id, offer_id, token, created_at)
             VALUES (:id, :offer_id, :token, :created_at)
             ON DUPLICATE KEY UPDATE token = :token2, created_at = :created_at2'
        )->execute([
            'id' => $token->id,
            'offer_id' => $token->offerId,
            'token' => $token->token,
            'created_at' => $token->createdAt->format('Y-m-d H:i:s'),
            'token2' => $token->token,
            'created_at2' => $token->createdAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function findByOfferId(string $offerId): ?OfferAcceptanceToken
    {
        $stmt = $this->pdo->prepare('SELECT * FROM offer_acceptance_tokens WHERE offer_id = :offer_id');
        $stmt->execute(['offer_id' => $offerId]);
        $row = $stmt->fetch();

        return $row ? $this->hydrate($row) : null;
    }

    public function findByToken(string $token): ?OfferAcceptanceToken
    {
        $stmt = $this->pdo->prepare('SELECT * FROM offer_acceptance_tokens WHERE token = :token');
        $stmt->execute(['token' => $token]);
        $row = $stmt->fetch();

        return $row ? $this->hydrate($row) : null;
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): OfferAcceptanceToken
    {
        return new OfferAcceptanceToken(
            id: $row['id'],
            offerId: $row['offer_id'],
            token: $row['token'],
            createdAt: new DateTimeImmutable($row['created_at']),
        );
    }
}
