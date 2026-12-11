<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Inquiry\Inquiry;
use App\Domain\Inquiry\InquiryItem;
use App\Domain\Inquiry\InquiryRepositoryInterface;
use App\Domain\Inquiry\InquirySource;
use App\Domain\Inquiry\InquiryStatus;
use DateTimeImmutable;
use PDO;

final class MariadbInquiryRepository implements InquiryRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(Inquiry $inquiry): void
    {
        $this->pdo->prepare(
            'INSERT INTO inquiries (id, customer_id, source, status, company_name, first_name, last_name, email, phone, street,
                 postal_code, city, event_type, event_location, start_date, end_date, message, offer_id, ip_address, created_at)
             VALUES (:id, :customer_id, :source, :status, :company_name, :first_name, :last_name, :email, :phone, :street,
                 :postal_code, :city, :event_type, :event_location, :start_date, :end_date, :message, :offer_id, :ip_address, :created_at)
             ON DUPLICATE KEY UPDATE customer_id = VALUES(customer_id), status = VALUES(status), offer_id = VALUES(offer_id)'
        )->execute([
            'id' => $inquiry->id,
            'customer_id' => $inquiry->customerId,
            'source' => $inquiry->source->value,
            'status' => $inquiry->status->value,
            'company_name' => $inquiry->companyName,
            'first_name' => $inquiry->firstName,
            'last_name' => $inquiry->lastName,
            'email' => $inquiry->email,
            'phone' => $inquiry->phone,
            'street' => $inquiry->street,
            'postal_code' => $inquiry->postalCode,
            'city' => $inquiry->city,
            'event_type' => $inquiry->eventType,
            'event_location' => $inquiry->eventLocation,
            'start_date' => $inquiry->startDate?->format('Y-m-d'),
            'end_date' => $inquiry->endDate?->format('Y-m-d'),
            'message' => $inquiry->message,
            'offer_id' => $inquiry->offerId,
            'ip_address' => $inquiry->ipAddress,
            'created_at' => $inquiry->createdAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function findById(string $id): ?Inquiry
    {
        $stmt = $this->pdo->prepare('SELECT * FROM inquiries WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $this->hydrate($row);
    }

    public function findItems(string $inquiryId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM inquiry_items WHERE inquiry_id = :id ORDER BY sort_order, article_name');
        $stmt->execute(['id' => $inquiryId]);

        return array_map(static fn (array $row): InquiryItem => new InquiryItem(
            id: (string) $row['id'],
            inquiryId: (string) $row['inquiry_id'],
            articleId: $row['article_id'] !== null ? (string) $row['article_id'] : null,
            articleName: (string) $row['article_name'],
            quantity: (int) $row['quantity'],
            sortOrder: (int) $row['sort_order'],
        ), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function replaceItems(string $inquiryId, array $items): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM inquiry_items WHERE inquiry_id = :id')->execute(['id' => $inquiryId]);
            $insert = $this->pdo->prepare(
                'INSERT INTO inquiry_items (id, inquiry_id, article_id, article_name, quantity, sort_order)
                 VALUES (:id, :inquiry_id, :article_id, :article_name, :quantity, :sort_order)'
            );
            foreach ($items as $item) {
                $insert->execute([
                    'id' => $item->id,
                    'inquiry_id' => $inquiryId,
                    'article_id' => $item->articleId,
                    'article_name' => $item->articleName,
                    'quantity' => $item->quantity,
                    'sort_order' => $item->sortOrder,
                ]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function search(?InquiryStatus $status, int $limit, int $offset): array
    {
        $sql = 'SELECT * FROM inquiries' . ($status !== null ? ' WHERE status = :status' : '')
            . ' ORDER BY created_at DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($status !== null ? ['status' => $status->value] : []);

        return array_map(fn (array $row): Inquiry => $this->hydrate($row), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function count(?InquiryStatus $status): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM inquiries' . ($status !== null ? ' WHERE status = :status' : ''));
        $stmt->execute($status !== null ? ['status' => $status->value] : []);

        return (int) $stmt->fetchColumn();
    }

    public function findByCustomer(string $customerId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM inquiries WHERE customer_id = :id ORDER BY created_at DESC');
        $stmt->execute(['id' => $customerId]);

        return array_map(fn (array $row): Inquiry => $this->hydrate($row), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): Inquiry
    {
        $nullable = static fn (string $key): ?string => $row[$key] !== null ? (string) $row[$key] : null;

        return new Inquiry(
            id: (string) $row['id'],
            customerId: $nullable('customer_id'),
            source: InquirySource::from((string) $row['source']),
            status: InquiryStatus::from((string) $row['status']),
            companyName: $nullable('company_name'),
            firstName: (string) $row['first_name'],
            lastName: (string) $row['last_name'],
            email: (string) $row['email'],
            phone: $nullable('phone'),
            street: $nullable('street'),
            postalCode: $nullable('postal_code'),
            city: $nullable('city'),
            eventType: $nullable('event_type'),
            eventLocation: $nullable('event_location'),
            startDate: $row['start_date'] !== null ? new DateTimeImmutable((string) $row['start_date']) : null,
            endDate: $row['end_date'] !== null ? new DateTimeImmutable((string) $row['end_date']) : null,
            message: $nullable('message'),
            offerId: $nullable('offer_id'),
            ipAddress: $nullable('ip_address'),
            createdAt: new DateTimeImmutable((string) $row['created_at']),
        );
    }
}
