<?php

declare(strict_types=1);

namespace App\Application\Inspection;

use App\Domain\Inspection\InspectionAssignmentRepositoryInterface;
use App\Domain\Inspection\InspectionType;
use App\Domain\Inspection\InspectionTypeRepositoryInterface;

/**
 * Assignment of inspection types to an article (article form, cable rules,
 * power distributors). Power distributors always need the electrical
 * inspection; the protection class is required as soon as an assigned type
 * has limits that depend on it.
 */
final class ArticleInspectionAssignment
{
    public function __construct(
        private readonly InspectionTypeRepositoryInterface $types,
        private readonly InspectionAssignmentRepositoryInterface $assignments,
    ) {
    }

    /**
     * @param string[]|null $typeIds null = keep the current assignment of $articleId
     * @param array<string, ?string> $intervals type id => raw article specific interval (months)
     * @return array{assignments: array<string, ?int>, errors: array<string, string>, needsProtectionClass: bool}
     */
    public function resolve(?array $typeIds, array $intervals, bool $forceElectrical, bool $isBundle, ?string $articleId = null): array
    {
        if ($isBundle) {
            return ['assignments' => [], 'errors' => [], 'needsProtectionClass' => false];
        }
        $typesById = [];
        foreach ($this->types->findAll() as $type) {
            $typesById[$type->id] = $type;
        }

        $assignments = [];
        $errors = [];
        if ($typeIds === null) {
            $assignments = $articleId !== null ? $this->assignments->forArticle($articleId) : [];
        } else {
            foreach (array_unique($typeIds) as $typeId) {
                if (!is_string($typeId) || !isset($typesById[$typeId])) {
                    continue;
                }
                $raw = trim((string) ($intervals[$typeId] ?? ''));
                $interval = null;
                if ($raw !== '') {
                    $parsed = filter_var($raw, FILTER_VALIDATE_INT);
                    if ($parsed === false || $parsed < 1 || $parsed > 240) {
                        $errors['inspectionTypeIds'] = sprintf('„%s“: Das Prüfintervall muss zwischen 1 und 240 Monaten liegen (leer = Standard des Prüfungstyps).', $typesById[$typeId]->name);
                    } else {
                        $interval = $parsed;
                    }
                }
                $assignments[$typeId] = $interval;
            }
        }

        if ($forceElectrical) {
            foreach ($typesById as $type) {
                if ($type->systemKey === InspectionType::SYSTEM_ELECTRICAL && !array_key_exists($type->id, $assignments)) {
                    $assignments[$type->id] = null;
                }
            }
        }

        $needsProtectionClass = false;
        foreach (array_keys($assignments) as $typeId) {
            if (isset($typesById[$typeId]) && $typesById[$typeId]->hasClassDependentFields()) {
                $needsProtectionClass = true;
            }
        }

        return ['assignments' => $assignments, 'errors' => $errors, 'needsProtectionClass' => $needsProtectionClass];
    }

    /** @param array<string, ?int> $assignments */
    public function save(string $articleId, array $assignments): void
    {
        $this->assignments->setForArticle($articleId, $assignments);
    }

    /** @return array<string, ?int> */
    public function forArticle(string $articleId): array
    {
        return $this->assignments->forArticle($articleId);
    }

    /** @return string[] inspection type ids of a cable type */
    public function forCableType(string $cableTypeId): array
    {
        return $this->assignments->forCableType($cableTypeId);
    }
}
