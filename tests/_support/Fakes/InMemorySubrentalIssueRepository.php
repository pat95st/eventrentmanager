<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\Subrental\SubrentalIssue;
use App\Domain\Subrental\SubrentalIssueRepositoryInterface;

final class InMemorySubrentalIssueRepository implements SubrentalIssueRepositoryInterface
{
    /** @var array<string, SubrentalIssue> */
    public array $issues = [];

    public function save(SubrentalIssue $issue): void
    {
        $this->issues[$issue->id] = $issue;
    }

    public function delete(string $id): void
    {
        unset($this->issues[$id]);
    }

    public function findById(string $id): ?SubrentalIssue
    {
        return $this->issues[$id] ?? null;
    }

    public function findByRental(string $rentalId): array
    {
        return array_values(array_filter($this->issues, static fn (SubrentalIssue $i) => $i->rentalId === $rentalId));
    }

    public function findByItems(array $subrentalItemIds): array
    {
        return array_values(array_filter($this->issues, static fn (SubrentalIssue $i) => in_array($i->subrentalItemId, $subrentalItemIds, true)));
    }

    public function findByRentalAndItem(string $rentalId, string $subrentalItemId): ?SubrentalIssue
    {
        foreach ($this->issues as $issue) {
            if ($issue->rentalId === $rentalId && $issue->subrentalItemId === $subrentalItemId) {
                return $issue;
            }
        }

        return null;
    }
}
