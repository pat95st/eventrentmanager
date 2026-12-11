<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Federation\PartnerRequestItemLinkRepositoryInterface;
use App\Shared\Uuid;
use PDO;

final class MariadbPartnerRequestItemLinkRepository implements PartnerRequestItemLinkRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findByRequest(string $requestId): array
    {
        return $this->findByRequests([$requestId])[$requestId] ?? [];
    }

    public function findByRequests(array $requestIds): array
    {
        $requestIds = array_values(array_unique($requestIds));
        if ($requestIds === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($requestIds), '?'));
        $statement = $this->pdo->prepare(
            "SELECT partner_request_id, partner_article_id, article_id FROM partner_request_item_links
             WHERE partner_request_id IN ($placeholders)",
        );
        $statement->execute($requestIds);

        $result = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $result[(string) $row['partner_request_id']][(string) $row['partner_article_id']] = (string) $row['article_id'];
        }

        return $result;
    }

    public function replaceForRequest(string $requestId, array $links): void
    {
        $this->pdo->prepare('DELETE FROM partner_request_item_links WHERE partner_request_id = :id')->execute(['id' => $requestId]);
        $insert = $this->pdo->prepare(
            'INSERT INTO partner_request_item_links (id, partner_request_id, partner_article_id, article_id, created_at)
             VALUES (:id, :request_id, :partner_article_id, :article_id, NOW())',
        );
        foreach ($links as $partnerArticleId => $articleId) {
            if ($articleId === '') {
                continue;
            }
            $insert->execute([
                'id' => Uuid::v4(),
                'request_id' => $requestId,
                'partner_article_id' => (string) $partnerArticleId,
                'article_id' => $articleId,
            ]);
        }
    }
}
