<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

/** Which inspection types apply to which articles and cable types. */
interface InspectionAssignmentRepositoryInterface
{
    /** @return array<string, ?int> inspection type id => article specific interval in months (null = type default) */
    public function forArticle(string $articleId): array;

    /**
     * @param string[] $articleIds
     * @return array<string, array<string, ?int>> article id => (type id => interval override)
     */
    public function forArticles(array $articleIds): array;

    /** @param array<string, ?int> $assignments type id => interval override */
    public function setForArticle(string $articleId, array $assignments): void;

    /** @return string[] inspection type ids */
    public function forCableType(string $cableTypeId): array;

    /** @return array<string, string[]> cable type id => inspection type ids */
    public function allCableTypes(): array;

    /** @param string[] $inspectionTypeIds */
    public function setForCableType(string $cableTypeId, array $inspectionTypeIds): void;

    /**
     * Not sold inventory numbers of active articles that have inspection
     * types assigned, one row per unit and type.
     *
     * @return list<array{inventoryNumberId: string, number: string, articleId: string, articleLabel: string, protectionClass: ?string, inspectionTypeId: string, intervalOverride: ?int}>
     */
    public function unitsRequiringInspection(?string $inspectionTypeId = null): array;
}
