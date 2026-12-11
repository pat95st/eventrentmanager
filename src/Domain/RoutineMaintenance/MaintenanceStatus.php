<?php

declare(strict_types=1);

namespace App\Domain\RoutineMaintenance;

/** State of a routine maintenance rule for one unit. */
enum MaintenanceStatus: string
{
    case Ok = 'ok';
    case DueSoon = 'due_soon';
    case Due = 'due';
    case InProgress = 'in_progress'; // generated RMA is still open
    case NotApplicable = 'not_applicable'; // no usable threshold (e.g. hours rule without counter)

    public function label(): string
    {
        return match ($this) {
            self::Ok => 'In Ordnung',
            self::DueSoon => 'Bald fällig',
            self::Due => 'Fällig',
            self::InProgress => 'In Wartung',
            self::NotApplicable => 'Nicht anwendbar',
        };
    }

    public function needsAttention(): bool
    {
        return $this === self::DueSoon || $this === self::Due || $this === self::InProgress;
    }

    /** Due or open maintenance: the issue policy of the template applies. */
    public function isDue(): bool
    {
        return $this === self::Due || $this === self::InProgress;
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Ok => 'bg-emerald-50 text-emerald-800 ring-1 ring-inset ring-emerald-300 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-700',
            self::DueSoon => 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-300 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-700',
            self::Due => 'bg-red-50 text-red-800 ring-1 ring-inset ring-red-300 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-700',
            self::InProgress => 'bg-sky-50 text-sky-800 ring-1 ring-inset ring-sky-300 dark:bg-sky-950/40 dark:text-sky-300 dark:ring-sky-700',
            self::NotApplicable => 'bg-slate-100 text-slate-600 ring-1 ring-inset ring-slate-300 dark:bg-slate-800 dark:text-slate-400 dark:ring-slate-600',
        };
    }
}
