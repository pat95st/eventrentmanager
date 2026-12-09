<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

/** What happens at issue while the required deposit is not secured (migration 194). */
enum DepositIssuePolicy: string
{
    case Allow = 'allow';
    case Warn = 'warn';
    case Block = 'block';

    public function label(): string
    {
        return match ($this) {
            self::Allow => 'Ausgabe erlauben',
            self::Warn => 'Warnen (Hinweis auf der Ausgabe-Checkliste)',
            self::Block => 'Ausgabe sperren, bis die Kaution hinterlegt ist',
        };
    }
}
