<?php

declare(strict_types=1);

namespace App\Domain\Damage;

/** Who bears the cost of a damage. Only "kunde" can be billed. */
enum DamageLiability: string
{
    case Kunde = 'kunde';
    case Kulanz = 'kulanz';
    case Intern = 'intern';

    public function label(): string
    {
        return match ($this) {
            self::Kunde => 'Kunde',
            self::Kulanz => 'Kulanz',
            self::Intern => 'Intern',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Kunde => 'Der Kunde haftet, der Schaden wird ihm berechnet.',
            self::Kulanz => 'Der Kunde wäre haftbar, wir verzichten aber auf eine Berechnung.',
            self::Intern => 'Eigene Schuld oder Verschleiß, kein Kunde beteiligt.',
        };
    }
}
