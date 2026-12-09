<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Shared\AmountInput;

/** Shared input parsing of the damage handlers. */
trait ParsesDamageInput
{
    /** @param array<string, string> $errors */
    private function parseAmount(?string $value, string $field, array &$errors): ?string
    {
        try {
            return AmountInput::normalize($value, 9999999.99);
        } catch (\InvalidArgumentException) {
            $errors[$field] = 'Bitte einen gültigen Betrag in Euro angeben, z. B. 120,00.';

            return null;
        }
    }

    private function nullIfBlank(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
