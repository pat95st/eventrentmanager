<?php

declare(strict_types=1);

namespace App\Application\CustomerPortal;

/**
 * Read access of the customer portal (Migration 206), always scoped to one
 * customer. Drafts are never returned; invoices only once they are sent.
 * Rows are plain arrays for the portal views.
 */
interface CustomerPortalReadModelInterface
{
    /** @return list<array{id: string, number: string, status: string, startDate: ?string, endDate: ?string, location: ?string, validUntil: ?string, createdAt: string}> */
    public function offers(string $customerId): array;

    /** @return list<array{id: string, number: string, status: string, startDate: ?string, endDate: ?string, location: ?string, createdAt: string}> */
    public function orderConfirmations(string $customerId): array;

    /** @return list<array{id: string, number: string, status: string, invoiceDate: ?string, dueDate: ?string, paymentToken: ?string}> */
    public function invoices(string $customerId): array;

    /** @return list<array{id: string, number: string, invoiceNumber: string, date: ?string}> issued corrections of the customer's invoices */
    public function corrections(string $customerId): array;

    /** @return list<array{id: string, rentalId: string, eventName: string, type: string, amount: string, bookedOn: string}> */
    public function depositTransactions(string $customerId): array;

    /** @return list<array{id: string, eventName: string, location: ?string, startDate: string, endDate: string}> newest first */
    public function rentals(string $customerId): array;

    /** @return array{id: string, eventName: string, location: ?string, startDate: string, endDate: string, checklistToken: ?string}|null */
    public function rental(string $customerId, string $rentalId): ?array;

    /** @return list<array{name: string, quantity: int}> */
    public function rentalItems(string $rentalId): array;

    /**
     * Ids of the documents linked to a rental (offers converted into it or
     * linked to it, order confirmations and invoices created for it).
     *
     * @return array{offers: list<string>, orderConfirmations: list<string>, invoices: list<string>}
     */
    public function rentalDocumentIds(string $rentalId): array;

    /** Whether the customer may download the document ($type: offer, order_confirmation, invoice, correction, deposit). */
    public function ownsDocument(string $customerId, string $type, string $id): bool;
}
