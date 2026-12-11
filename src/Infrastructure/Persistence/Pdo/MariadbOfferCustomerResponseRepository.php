<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Offer\OfferCustomerResponse;
use App\Domain\Offer\OfferCustomerResponseKind;
use App\Domain\Offer\OfferCustomerResponseRepositoryInterface;
use DateTimeImmutable;
use PDO;

final class MariadbOfferCustomerResponseRepository implements OfferCustomerResponseRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function add(OfferCustomerResponse $response): void
    {
        $this->pdo->prepare(
            'INSERT INTO offer_customer_responses
                (id, offer_id, kind, signer_name, message, terms_version_id, offer_snapshot,
                 order_confirmation_id, rental_id, ip_address, user_agent, created_at)
             VALUES
                (:id, :offer_id, :kind, :signer_name, :message, :terms_version_id, :offer_snapshot,
                 :order_confirmation_id, :rental_id, :ip_address, :user_agent, :created_at)'
        )->execute([
            'id' => $response->id,
            'offer_id' => $response->offerId,
            'kind' => $response->kind->value,
            'signer_name' => $response->signerName,
            'message' => $response->message,
            'terms_version_id' => $response->termsVersionId,
            'offer_snapshot' => $response->offerSnapshot,
            'order_confirmation_id' => $response->orderConfirmationId,
            'rental_id' => $response->rentalId,
            'ip_address' => $response->ipAddress,
            'user_agent' => $response->userAgent,
            'created_at' => $response->createdAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function findByOffer(string $offerId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM offer_customer_responses WHERE offer_id = :offer_id ORDER BY created_at DESC, id DESC');
        $stmt->execute(['offer_id' => $offerId]);

        return array_map($this->hydrate(...), $stmt->fetchAll());
    }

    public function findAcceptanceByOffer(string $offerId): ?OfferCustomerResponse
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM offer_customer_responses WHERE offer_id = :offer_id AND kind = 'accepted' ORDER BY created_at DESC LIMIT 1"
        );
        $stmt->execute(['offer_id' => $offerId]);
        $row = $stmt->fetch();

        return $row ? $this->hydrate($row) : null;
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): OfferCustomerResponse
    {
        return new OfferCustomerResponse(
            id: $row['id'],
            offerId: $row['offer_id'],
            kind: OfferCustomerResponseKind::from($row['kind']),
            signerName: $row['signer_name'],
            message: $row['message'],
            termsVersionId: $row['terms_version_id'],
            offerSnapshot: $row['offer_snapshot'],
            orderConfirmationId: $row['order_confirmation_id'],
            rentalId: $row['rental_id'],
            ipAddress: $row['ip_address'],
            userAgent: $row['user_agent'],
            createdAt: new DateTimeImmutable($row['created_at']),
        );
    }
}
