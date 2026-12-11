<?php

declare(strict_types=1);

namespace App\Domain\Subrental;

interface SubrentalIssueRepositoryInterface
{
    public function save(SubrentalIssue $issue): void;

    public function delete(string $id): void;

    public function findById(string $id): ?SubrentalIssue;

    /** @return SubrentalIssue[] */
    public function findByRental(string $rentalId): array;

    /**
     * @param string[] $subrentalItemIds
     * @return SubrentalIssue[]
     */
    public function findByItems(array $subrentalItemIds): array;

    public function findByRentalAndItem(string $rentalId, string $subrentalItemId): ?SubrentalIssue;
}
