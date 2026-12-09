<?php

declare(strict_types=1);

namespace App\Application\Deposit;

enum DepositStatus: string
{
    case None = 'none';
    case Open = 'open';
    case Partial = 'partial';
    case Secured = 'secured';
    case ToRefund = 'to_refund';
    case Settled = 'settled';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Keine Kaution',
            self::Open => 'Offen',
            self::Partial => 'Teilweise hinterlegt',
            self::Secured => 'Hinterlegt',
            self::ToRefund => 'Zu erstatten',
            self::Settled => 'Abgeschlossen',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::None, self::Settled => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
            self::Open => 'bg-amber-100 text-amber-800 dark:bg-amber-950/40 dark:text-amber-400',
            self::Partial => 'bg-orange-100 text-orange-800 dark:bg-orange-950/40 dark:text-orange-400',
            self::Secured => 'bg-green-100 text-green-700 dark:bg-green-950/40 dark:text-green-400',
            self::ToRefund => 'bg-violet-100 text-violet-800 dark:bg-violet-900/40 dark:text-violet-300',
        };
    }
}
