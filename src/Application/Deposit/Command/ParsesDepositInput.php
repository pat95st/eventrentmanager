<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Shared\AmountInput;

trait ParsesDepositInput
{
    /** @param array<string, string> $errors */
    private function parseAmount(?string $value, string $field, array &$errors): ?string
    {
        try {
            return AmountInput::normalize($value, 9999999.99);
        } catch (\InvalidArgumentException) {
            $errors[$field] = 'Bitte einen gültigen Betrag in Euro angeben, z. B. 150,00.';

            return null;
        }
    }

    private function nullIfBlank(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
