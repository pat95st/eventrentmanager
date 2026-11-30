<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

use App\Domain\Article\ProtectionClass;
use App\Shared\Uuid;

/**
 * Validates the raw form input of an inspection against the fields of its
 * type and builds the value snapshots (label, unit, limits resolved for the
 * protection class of the article).
 */
final class InspectionEvaluator
{
    private const MAX_TEXT_LENGTH = 1000;

    /** @param array<string, ?string> $input field id => raw value ("1"/"0" for yes/no) */
    public static function evaluate(InspectionType $type, ?ProtectionClass $protectionClass, array $input): InspectionEvaluation
    {
        $values = [];
        $errors = [];
        foreach ($type->activeFields() as $field) {
            if (!$field->appliesTo($protectionClass)) {
                continue;
            }
            $raw = trim((string) ($input[$field->id] ?? ''));
            $key = 'field_' . $field->id;
            $value = null;

            if ($raw !== '') {
                switch ($field->fieldType) {
                    case InspectionFieldType::Number:
                        $normalized = str_replace(',', '.', str_replace(' ', '', $raw));
                        if (!is_numeric($normalized)) {
                            $errors[$key] = sprintf('„%s“: Bitte eine gültige Zahl angeben.', $field->label);
                            continue 2;
                        }
                        $value = self::normalizeNumber($normalized);
                        break;
                    case InspectionFieldType::Boolean:
                        if (!in_array($raw, ['1', '0'], true)) {
                            $errors[$key] = sprintf('„%s“: Bitte Ja oder Nein wählen.', $field->label);
                            continue 2;
                        }
                        $value = $raw;
                        break;
                    case InspectionFieldType::Text:
                        $value = mb_substr($raw, 0, self::MAX_TEXT_LENGTH);
                        break;
                }
            }

            if ($value === null && $field->isRequired) {
                $errors[$key] = sprintf('Bitte „%s“ angeben.', $field->label);
                continue;
            }

            $limits = $field->limitsFor($protectionClass);
            $values[] = new InspectionValue(
                id: Uuid::v4(),
                fieldId: $field->id,
                label: $field->label,
                fieldType: $field->fieldType,
                unit: $field->unit,
                minValue: $field->fieldType === InspectionFieldType::Number ? $limits['min'] : null,
                maxValue: $field->fieldType === InspectionFieldType::Number ? $limits['max'] : null,
                expectedBool: $field->fieldType === InspectionFieldType::Boolean ? $field->expectedBool : null,
                value: $value,
                sortOrder: $field->sortOrder,
            );
        }

        $violations = [];
        foreach ($values as $value) {
            $message = $value->violation();
            if ($message !== null) {
                $violations[] = $message;
            }
        }

        return new InspectionEvaluation($values, $errors, $violations);
    }

    private static function normalizeNumber(string $value): string
    {
        $float = (float) $value;
        $formatted = number_format($float, 4, '.', '');
        $formatted = rtrim(rtrim($formatted, '0'), '.');

        return $formatted === '-0' ? '0' : $formatted;
    }
}
