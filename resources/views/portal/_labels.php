<?php
/**
 * Labels of the customer portal (Migration 206): status badges and dates.
 *
 * @return array{offer: callable(string): array{string, string}, orderConfirmation: callable(string): array{string, string}, invoice: callable(string): array{string, string}, date: callable(?string): string, period: callable(?string, ?string): string, money: callable(string): string}
 */

$date = static fn (?string $value): string => $value !== null && $value !== '' ? (new DateTimeImmutable($value))->format('d.m.Y') : '–';

return [
    'offer' => static fn (string $status): array => match ($status) {
        'sent' => ['Offen', 'info'],
        'accepted' => ['Angenommen', 'ok'],
        'declined' => ['Abgelehnt', 'err'],
        'expired' => ['Abgelaufen', ''],
        default => [$status, ''],
    },
    'orderConfirmation' => static fn (string $status): array => match ($status) {
        'sent' => ['Versendet', 'info'],
        'confirmed' => ['Bestätigt', 'ok'],
        'cancelled' => ['Storniert', 'err'],
        default => [$status, ''],
    },
    'invoice' => static fn (string $status): array => match ($status) {
        'sent' => ['Offen', 'warn'],
        'paid' => ['Bezahlt', 'ok'],
        'cancelled' => ['Storniert', 'err'],
        default => [$status, ''],
    },
    'date' => $date,
    'period' => static function (?string $start, ?string $end) use ($date): string {
        if ($start === null || $end === null) {
            return 'Zeitraum offen';
        }

        return $start === $end ? $date($start) : $date($start) . ' – ' . $date($end);
    },
    'money' => static fn (string $amount): string => number_format((float) $amount, 2, ',', '.') . ' €',
];
