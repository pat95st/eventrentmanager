<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Application\CustomerPortal\CustomerPortalReadModelInterface;
use PDO;

final class PdoCustomerPortalReadModel implements CustomerPortalReadModelInterface
{
    private const VISIBLE_INVOICE_STATUSES = "('sent', 'paid', 'cancelled')";

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function offers(string $customerId): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (string) $r['id'],
            'number' => (string) $r['offer_number'],
            'status' => (string) $r['status'],
            'startDate' => self::str($r['start_date']),
            'endDate' => self::str($r['end_date']),
            'location' => self::str($r['event_location']),
            'validUntil' => self::str($r['valid_until']),
            'createdAt' => (string) $r['created_at'],
        ], $this->rows(
            "SELECT id, offer_number, status, start_date, end_date, event_location, valid_until, created_at
             FROM offers WHERE customer_id = :c AND status <> 'draft' ORDER BY created_at DESC",
            ['c' => $customerId],
        ));
    }

    public function orderConfirmations(string $customerId): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (string) $r['id'],
            'number' => (string) $r['order_confirmation_number'],
            'status' => (string) $r['status'],
            'startDate' => self::str($r['start_date']),
            'endDate' => self::str($r['end_date']),
            'location' => self::str($r['event_location']),
            'createdAt' => (string) $r['created_at'],
        ], $this->rows(
            "SELECT id, order_confirmation_number, status, start_date, end_date, event_location, created_at
             FROM order_confirmations WHERE customer_id = :c AND status <> 'draft' ORDER BY created_at DESC",
            ['c' => $customerId],
        ));
    }

    public function invoices(string $customerId): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (string) $r['id'],
            'number' => (string) $r['invoice_number'],
            'status' => (string) $r['status'],
            'invoiceDate' => self::str($r['invoice_date']),
            'dueDate' => self::str($r['due_date']),
            'paymentToken' => self::str($r['token']),
        ], $this->rows(
            'SELECT i.id, i.invoice_number, i.status, i.invoice_date, i.due_date, l.token
             FROM invoices i LEFT JOIN invoice_payment_links l ON l.invoice_id = i.id
             WHERE i.customer_id = :c AND i.invoice_number IS NOT NULL AND i.status IN ' . self::VISIBLE_INVOICE_STATUSES . '
             ORDER BY i.invoice_date DESC, i.invoice_number DESC',
            ['c' => $customerId],
        ));
    }

    public function corrections(string $customerId): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (string) $r['id'],
            'number' => (string) $r['correction_number'],
            'invoiceNumber' => (string) $r['invoice_number'],
            'date' => self::str($r['correction_date']),
        ], $this->rows(
            "SELECT c.id, c.correction_number, c.correction_date, i.invoice_number
             FROM invoice_corrections c JOIN invoices i ON i.id = c.invoice_id
             WHERE i.customer_id = :c AND c.status = 'issued' AND c.correction_number IS NOT NULL
             ORDER BY c.correction_date DESC, c.correction_number DESC",
            ['c' => $customerId],
        ));
    }

    public function depositTransactions(string $customerId): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (string) $r['id'],
            'rentalId' => (string) $r['rental_id'],
            'eventName' => (string) $r['event_name'],
            'type' => (string) $r['type'],
            'amount' => (string) $r['amount'],
            'bookedOn' => (string) $r['booked_on'],
        ], $this->rows(
            'SELECT t.id, d.rental_id, r.event_name, t.type, t.amount, t.booked_on
             FROM deposit_transactions t
             JOIN deposits d ON d.id = t.deposit_id
             JOIN rentals r ON r.id = d.rental_id
             WHERE r.customer_id = :c
             ORDER BY t.booked_on DESC, t.created_at DESC',
            ['c' => $customerId],
        ));
    }

    public function rentals(string $customerId): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (string) $r['id'],
            'eventName' => (string) $r['event_name'],
            'location' => self::str($r['event_location']),
            'startDate' => (string) $r['start_date'],
            'endDate' => (string) $r['end_date'],
        ], $this->rows(
            'SELECT id, event_name, event_location, start_date, end_date FROM rentals WHERE customer_id = :c ORDER BY start_date DESC',
            ['c' => $customerId],
        ));
    }

    public function rental(string $customerId, string $rentalId): ?array
    {
        $rows = $this->rows(
            'SELECT r.id, r.event_name, r.event_location, r.start_date, r.end_date, t.token
             FROM rentals r LEFT JOIN rental_customer_checklist_tokens t ON t.rental_id = r.id
             WHERE r.id = :id AND r.customer_id = :c',
            ['id' => $rentalId, 'c' => $customerId],
        );
        if ($rows === []) {
            return null;
        }
        $r = $rows[0];

        return [
            'id' => (string) $r['id'],
            'eventName' => (string) $r['event_name'],
            'location' => self::str($r['event_location']),
            'startDate' => (string) $r['start_date'],
            'endDate' => (string) $r['end_date'],
            'checklistToken' => self::str($r['token']),
        ];
    }

    public function rentalItems(string $rentalId): array
    {
        return array_map(static fn (array $r): array => ['name' => (string) $r['name'], 'quantity' => (int) $r['quantity']], $this->rows(
            'SELECT a.name, ri.quantity FROM rental_items ri JOIN articles a ON a.id = ri.article_id
             WHERE ri.rental_id = :id ORDER BY a.name',
            ['id' => $rentalId],
        ));
    }

    public function rentalDocumentIds(string $rentalId): array
    {
        $column = fn (string $sql): array => array_values(array_map('strval', array_column($this->rows($sql, ['r1' => $rentalId, 'r2' => $rentalId]), 'id')));

        return [
            'offers' => $column("SELECT id FROM offers WHERE (converted_rental_id = :r1 OR source_rental_id = :r2) AND status <> 'draft'"),
            'orderConfirmations' => $column("SELECT id FROM order_confirmations WHERE (source_rental_id = :r1 OR source_offer_id IN (SELECT id FROM offers WHERE converted_rental_id = :r2)) AND status <> 'draft'"),
            'invoices' => $column('SELECT id FROM invoices WHERE (source_rental_id = :r1 OR source_offer_id IN (SELECT id FROM offers WHERE converted_rental_id = :r2))
                AND invoice_number IS NOT NULL AND status IN ' . self::VISIBLE_INVOICE_STATUSES),
        ];
    }

    public function ownsDocument(string $customerId, string $type, string $id): bool
    {
        $sql = match ($type) {
            'offer' => "SELECT 1 FROM offers WHERE id = :id AND customer_id = :c AND status <> 'draft'",
            'order_confirmation' => "SELECT 1 FROM order_confirmations WHERE id = :id AND customer_id = :c AND status <> 'draft'",
            'invoice' => 'SELECT 1 FROM invoices WHERE id = :id AND customer_id = :c AND invoice_number IS NOT NULL AND status IN ' . self::VISIBLE_INVOICE_STATUSES,
            'correction' => "SELECT 1 FROM invoice_corrections ic JOIN invoices i ON i.id = ic.invoice_id
                WHERE ic.id = :id AND i.customer_id = :c AND ic.status = 'issued'",
            'deposit' => 'SELECT 1 FROM deposit_transactions t JOIN deposits d ON d.id = t.deposit_id JOIN rentals r ON r.id = d.rental_id
                WHERE t.id = :id AND r.customer_id = :c',
            default => null,
        };

        return $sql !== null && $this->rows($sql, ['id' => $id, 'c' => $customerId]) !== [];
    }

    /**
     * @param array<string, string> $params
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, array $params): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_values($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    private static function str(mixed $value): ?string
    {
        return $value !== null ? (string) $value : null;
    }
}
