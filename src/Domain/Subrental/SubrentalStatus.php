<?php

declare(strict_types=1);

namespace App\Domain\Subrental;

/**
 * Status of a subrental (migration 199). From "ordered" on (except
 * "cancelled") the article positions count towards the availability of
 * their article for every day of the rental period. "received" and
 * "returned" are set automatically once everything arrived or went back
 * to the supplier (partial quantities per position), but can also be set
 * manually; "completed" is always set manually (e.g. after checking the
 * supplier invoice).
 */
enum SubrentalStatus: string
{
    case Draft = 'draft';
    case Ordered = 'ordered';
    case Received = 'received';
    case Returned = 'returned';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Entwurf',
            self::Ordered => 'Bestellt',
            self::Received => 'Erhalten',
            self::Returned => 'Zurückgegeben',
            self::Completed => 'Abgeschlossen',
            self::Cancelled => 'Storniert',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
            self::Ordered => 'bg-blue-100 text-blue-700 dark:bg-blue-950/40 dark:text-blue-400',
            self::Received => 'bg-amber-100 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300',
            self::Returned => 'bg-teal-100 text-teal-700 dark:bg-teal-950/40 dark:text-teal-300',
            self::Completed => 'bg-green-100 text-green-700 dark:bg-green-950/40 dark:text-green-400',
            self::Cancelled => 'bg-red-100 text-red-700 dark:bg-red-950/40 dark:text-red-400',
        };
    }

    /** Whether the article positions count towards the availability (and the report). */
    public function isActive(): bool
    {
        return $this !== self::Draft && $this !== self::Cancelled;
    }

    /** Whether the material may still be with us (or still has to arrive): return deadline is watched. */
    public function awaitsReturn(): bool
    {
        return $this === self::Ordered || $this === self::Received;
    }

    /** @return list<self> statuses that count towards availability and report */
    public static function active(): array
    {
        return [self::Ordered, self::Received, self::Returned, self::Completed];
    }
}
