<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

use DateTimeImmutable;

interface InspectionRightRepositoryInterface
{
    public function save(InspectionRight $right): void;

    public function findById(string $id): ?InspectionRight;

    /** @return InspectionRight[] ordered by name */
    public function findAll(bool $onlyActive = false): array;

    /** Assigned to an inspection type or a user. */
    public function isUsed(string $id): bool;

    public function delete(string $id): void;

    /** @return array<string, ?DateTimeImmutable> right id => valid until (null = unlimited) */
    public function forUser(string $userId): array;

    /** @param array<string, ?DateTimeImmutable> $rights right id => valid until */
    public function setForUser(string $userId, array $rights): void;

    /**
     * @param string[] $rightIds
     * @return array<string, array<string, ?DateTimeImmutable>> user id => (right id => valid until)
     */
    public function holdersOf(array $rightIds): array;
}
