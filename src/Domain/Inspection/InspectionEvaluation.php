<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

/** Result of InspectionEvaluator::evaluate(). */
final class InspectionEvaluation
{
    /**
     * @param InspectionValue[] $values snapshots of the recorded values
     * @param array<string, string> $errors input errors, key "field_<id>"
     * @param string[] $violations limit violations
     */
    public function __construct(
        public readonly array $values,
        public readonly array $errors,
        public readonly array $violations,
    ) {
    }
}
