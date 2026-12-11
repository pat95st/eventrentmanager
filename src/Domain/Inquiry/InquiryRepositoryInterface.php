<?php

declare(strict_types=1);

namespace App\Domain\Inquiry;

interface InquiryRepositoryInterface
{
    /** Insert or update (customer, status, offer). */
    public function save(Inquiry $inquiry): void;

    public function findById(string $id): ?Inquiry;

    /** @return InquiryItem[] sorted */
    public function findItems(string $inquiryId): array;

    /** @param InquiryItem[] $items */
    public function replaceItems(string $inquiryId, array $items): void;

    /** @return Inquiry[] newest first */
    public function search(?InquiryStatus $status, int $limit, int $offset): array;

    public function count(?InquiryStatus $status): int;

    /** @return Inquiry[] newest first */
    public function findByCustomer(string $customerId): array;
}
