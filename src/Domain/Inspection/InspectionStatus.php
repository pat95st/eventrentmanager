<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

use DateTimeImmutable;

/**
 * Derived (never stored) status of a unit for one inspection type, so it can
 * never drift away from the data.
 */
enum InspectionStatus: string
{
    case Valid = 'gueltig';
    case DueSoon = 'bald_faellig';
    case Expired = 'abgelaufen';
    case Failed = 'nicht_bestanden';
    case Missing = 'fehlt';
    case NotRequired = 'ohne_faelligkeit'; // type without interval and not inspected yet

    public static function compute(?Inspection $latest, ?int $effectiveIntervalMonths, int $dueSoonDays, DateTimeImmutable $today): self
    {
        if ($latest === null) {
            return $effectiveIntervalMonths === null ? self::NotRequired : self::Missing;
        }
        if (!$latest->passed) {
            return self::Failed;
        }
        $validUntil = $latest->validUntil();
        if ($validUntil === null) {
            return self::Valid;
        }
        if ($validUntil < $today) {
            return self::Expired;
        }
        if ($validUntil <= $today->modify('+' . max(0, $dueSoonDays) . ' days')) {
            return self::DueSoon;
        }

        return self::Valid;
    }

    public function label(): string
    {
        return match ($this) {
            self::Valid => 'Gültig',
            self::DueSoon => 'Bald fällig',
            self::Expired => 'Abgelaufen',
            self::Failed => 'Nicht bestanden',
            self::Missing => 'Noch nicht geprüft',
            self::NotRequired => 'Ohne Fälligkeit',
        };
    }

    public function needsAttention(): bool
    {
        return in_array($this, [self::DueSoon, self::Expired, self::Failed, self::Missing], true);
    }

    /** Tailwind classes for a status badge. */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Valid => 'bg-emerald-50 text-emerald-800 ring-1 ring-inset ring-emerald-300 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-700',
            self::DueSoon => 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-300 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-700',
            self::Expired, self::Failed, self::Missing => 'bg-red-50 text-red-700 ring-1 ring-inset ring-red-300 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-700',
            self::NotRequired => 'bg-slate-100 text-slate-700 ring-1 ring-inset ring-slate-300 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-600',
        };
    }

    /** @return InspectionStatus[] */
    public static function all(): array
    {
        return [self::Valid, self::DueSoon, self::Expired, self::Failed, self::Missing, self::NotRequired];
    }
}
