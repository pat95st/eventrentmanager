<?php

declare(strict_types=1);

namespace App\Domain\Damage;

/**
 * Lifecycle of a damage: gemeldet (reported) → bewertet (cost and liability
 * assessed) → abgerechnet (billed with a damage invoice) → erledigt (done).
 * verworfen (discarded) covers "no damage after all" and goodwill without
 * further action.
 */
enum DamageStatus: string
{
    // Missing accessory that the customer may still bring back (migration 209):
    // open, but not billable until it is confirmed.
    case Vorlaeufig = 'vorlaeufig';
    case Gemeldet = 'gemeldet';
    case Bewertet = 'bewertet';
    case Abgerechnet = 'abgerechnet';
    case Erledigt = 'erledigt';
    case Verworfen = 'verworfen';

    public function label(): string
    {
        return match ($this) {
            self::Vorlaeufig => 'Vorläufig',
            self::Gemeldet => 'Gemeldet',
            self::Bewertet => 'Bewertet',
            self::Abgerechnet => 'Abgerechnet',
            self::Erledigt => 'Erledigt',
            self::Verworfen => 'Verworfen',
        };
    }

    /** Still needs attention (not done and not discarded). */
    public function isOpen(): bool
    {
        return $this === self::Vorlaeufig || $this === self::Gemeldet || $this === self::Bewertet || $this === self::Abgerechnet;
    }

    /** Tailwind classes for a coloured status badge. */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Vorlaeufig => 'bg-orange-50 text-orange-800 ring-1 ring-inset ring-orange-300 dark:bg-orange-950/40 dark:text-orange-300 dark:ring-orange-700',
            self::Gemeldet => 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-300 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-700',
            self::Bewertet => 'bg-sky-50 text-sky-800 ring-1 ring-inset ring-sky-300 dark:bg-sky-950/40 dark:text-sky-300 dark:ring-sky-700',
            self::Abgerechnet => 'bg-violet-50 text-violet-800 ring-1 ring-inset ring-violet-300 dark:bg-violet-950/40 dark:text-violet-300 dark:ring-violet-700',
            self::Erledigt => 'bg-emerald-50 text-emerald-800 ring-1 ring-inset ring-emerald-300 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-700',
            self::Verworfen => 'bg-slate-100 text-slate-600 ring-1 ring-inset ring-slate-300 dark:bg-slate-800 dark:text-slate-400 dark:ring-slate-600',
        };
    }
}
