<?php

declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use App\Application\Deposit\DepositOverview;
use App\Domain\Customer\Customer;
use App\Domain\Deposit\DepositTransaction;
use App\Domain\Deposit\DepositTransactionType;
use App\Domain\Settings\CompanySettings;

/**
 * Receipt for a deposit entry (migration 193): collected ("Quittung über
 * eine Kaution") or refunded ("Auszahlungsbeleg"), with signature lines.
 * A deposit is no revenue, so the receipt carries no VAT.
 */
final class DepositReceiptPdfGenerator
{
    private const MARGIN = 56.0;

    public function generate(DepositOverview $overview, DepositTransaction $transaction, ?Customer $customer, CompanySettings $company): string
    {
        $writer = new SimplePdfWriter();
        $writer->addPage();
        $width = $writer->pageWidth();
        $y = $writer->pageHeight() - self::MARGIN;

        $companyLines = array_values(array_filter([
            $company->name,
            $company->street,
            trim(($company->postalCode ?? '') . ' ' . ($company->city ?? '')),
        ], static fn ($line) => $line !== null && trim($line) !== ''));
        foreach ($companyLines as $index => $line) {
            $writer->text(self::MARGIN, $y, $line, $index === 0 ? 11 : 9, $index === 0);
            $y -= 13;
        }
        $y -= 30;

        $refund = $transaction->type === DepositTransactionType::Refunded;
        $writer->text(self::MARGIN, $y, $refund ? 'Auszahlungsbeleg Kaution' : 'Quittung über eine Kaution', 16, true);
        $y -= 32;

        $rental = $overview->rental;
        $rows = [
            'Datum' => $transaction->bookedOn->format('d.m.Y'),
            'Kunde' => $customer?->displayName() ?? '–',
            'Veranstaltung' => $rental->eventName . ' (' . $rental->startDate->format('d.m.Y') . ' – ' . $rental->endDate->format('d.m.Y') . ')',
            'Vorgang' => $transaction->type->label(),
            'Zahlungsart' => $transaction->method?->label() ?? '–',
        ];
        if ($transaction->reference !== null) {
            $rows['Referenz'] = $transaction->reference;
        }
        foreach ($rows as $label => $value) {
            $writer->text(self::MARGIN, $y, $label . ':', 10, true);
            $writer->text(self::MARGIN + 110, $y, $value, 10);
            $y -= 16;
        }
        $y -= 10;
        $writer->filledRect(self::MARGIN, $y - 8, $width - 2 * self::MARGIN, 28);
        $writer->text(self::MARGIN + 10, $y, 'Betrag', 12, true);
        $writer->textRight($width - self::MARGIN - 10, $y, \App\Domain\Deposit\Money::format($transaction->cents()), 12, true);
        $y -= 40;

        $text = $refund
            ? 'Der oben genannte Betrag wurde aus der hinterlegten Kaution an den Kunden zurückgezahlt.'
            : 'Der oben genannte Betrag wurde als Kaution entgegengenommen. Die Kaution ist kein Entgelt und wird nach Rückgabe des Materials erstattet bzw. mit festgestellten Schäden verrechnet.';
        foreach ($this->wrap($writer, $text, $width - 2 * self::MARGIN, 10) as $line) {
            $writer->text(self::MARGIN, $y, $line, 10);
            $y -= 14;
        }
        if ($transaction->note !== null) {
            $y -= 4;
            foreach ($this->wrap($writer, 'Notiz: ' . $transaction->note, $width - 2 * self::MARGIN, 9) as $line) {
                $writer->text(self::MARGIN, $y, $line, 9, false, true);
                $y -= 12;
            }
        }
        $y -= 10;
        $writer->text(self::MARGIN, $y, 'Kaution gesamt hinterlegt (Stand heute): ' . $overview->formattedSecured(), 9, false, false, '0.35 0.35 0.35');

        $y -= 80;
        $half = ($width - 2 * self::MARGIN - 40) / 2;
        $writer->line(self::MARGIN, $y, self::MARGIN + $half, $y, 0.6, '0.3 0.3 0.3');
        $writer->line(self::MARGIN + $half + 40, $y, $width - self::MARGIN, $y, 0.6, '0.3 0.3 0.3');
        $writer->text(self::MARGIN, $y - 12, 'Ort, Datum, Unterschrift ' . ($refund ? 'Kunde' : 'Vermieter'), 8);
        $writer->text(self::MARGIN + $half + 40, $y - 12, 'Unterschrift ' . ($refund ? 'Vermieter' : 'Kunde'), 8);

        return $writer->output();
    }

    /** @return string[] */
    private function wrap(SimplePdfWriter $writer, string $text, float $maxWidth, float $fontSize): array
    {
        $lines = [];
        $current = '';
        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            $candidate = $current === '' ? $word : $current . ' ' . $word;
            if ($current !== '' && $writer->textWidth($candidate, $fontSize) > $maxWidth) {
                $lines[] = $current;
                $current = $word;
            } else {
                $current = $candidate;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }
}
