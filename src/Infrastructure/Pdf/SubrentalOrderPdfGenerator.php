<?php

declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use App\Application\Subrental\Query\SubrentalDetail;
use App\Domain\Customer\Customer;
use App\Domain\Settings\CompanySettings;
use App\Infrastructure\FileStorage\LocalFileStorage;

/**
 * Order / rental request of a subrental for the supplier (migration 198):
 * sender, supplier address and our customer number there, rental period,
 * return deadline, positions with net prices and, with direct billing, the
 * invoice address of the organizer.
 */
final class SubrentalOrderPdfGenerator
{
    private const MARGIN = 45.0;
    private const LINE = 13.0;

    public function __construct(private readonly LocalFileStorage $fileStorage)
    {
    }

    public function generate(SubrentalDetail $detail, CompanySettings $company, ?Customer $organizer = null): string
    {
        $entry = $detail->entry;
        $subrental = $entry->subrental;
        $writer = new SimplePdfWriter();
        $width = $writer->pageWidth();
        $height = $writer->pageHeight();
        $writer->addPage();

        $logo = $this->logoJpeg($company);
        if ($logo !== null) {
            [$logoWidth, $logoHeight] = $this->fit($logo, 120.0, 50.0);
            $writer->image($logo, $width - self::MARGIN - $logoWidth, $height - self::MARGIN - $logoHeight, $logoWidth, $logoHeight);
        }

        $y = $height - self::MARGIN - 4;
        $sender = implode(' · ', array_filter([$company->name, $company->street, trim(($company->postalCode ?? '') . ' ' . ($company->city ?? ''))]));
        if ($sender !== '') {
            $writer->text(self::MARGIN, $y, $sender, 7.5, false, false, '0.4 0.4 0.4');
        }
        $y -= 18;

        $supplier = $entry->supplier;
        if ($supplier !== null) {
            foreach (array_filter([$supplier->name, $supplier->street, trim($supplier->postalCode . ' ' . $supplier->city)]) as $line) {
                $writer->text(self::MARGIN, $y, $line, 10);
                $y -= self::LINE;
            }
        }
        $y -= 22;

        $writer->textInRole(SimplePdfWriter::ROLE_HEADING, self::MARGIN, $y, 'Mietanfrage / Bestellung ' . $subrental->subrentalNumber, 16, true);
        $y -= 24;

        $info = [
            'Datum: ' . (new \DateTimeImmutable())->format('d.m.Y'),
            'Mietzeitraum: ' . $subrental->rentFrom->format('d.m.Y') . ' – ' . $subrental->rentUntil->format('d.m.Y') . ' (' . $subrental->days() . ' Tage)',
            'Rückgabe bis: ' . $subrental->returnDueAt->format('d.m.Y, H:i') . ' Uhr',
        ];
        if ($supplier?->customerNumber !== null && trim($supplier->customerNumber) !== '') {
            $info[] = 'Unsere Kundennummer: ' . $supplier->customerNumber;
        }
        if ($entry->rental !== null) {
            $info[] = 'Veranstaltung: ' . $entry->rental->eventName
                . ($entry->rental->eventLocation !== null && trim($entry->rental->eventLocation) !== '' ? ' (' . $entry->rental->eventLocation . ')' : '');
        }
        foreach ($info as $line) {
            $writer->text(self::MARGIN, $y, $line, 10);
            $y -= self::LINE + 1;
        }
        $y -= 10;

        // Table
        $cols = ['qty' => self::MARGIN, 'label' => self::MARGIN + 40, 'price' => $width - self::MARGIN - 170, 'total' => $width - self::MARGIN];
        $previousRole = $writer->setFontRole(SimplePdfWriter::ROLE_TABLE);
        $writer->filledRect(self::MARGIN, $y - 5, $width - 2 * self::MARGIN, 17, '0.92 0.92 0.92');
        $writer->text($cols['qty'] + 2, $y, 'Menge', 9, true);
        $writer->text($cols['label'], $y, 'Bezeichnung', 9, true);
        $writer->text($cols['price'], $y, 'Preis netto', 9, true);
        $writer->textRight($cols['total'] - 2, $y, 'Summe netto', 9, true);
        $y -= 20;

        foreach ($entry->items as $view) {
            $item = $view->item;
            $labelLines = explode("\n", wordwrap($view->label, 52, "\n", true));
            if ($item->supplierSerials !== null) {
                foreach (explode("\n", wordwrap('Seriennummern: ' . str_replace(["\r\n", "\n"], ', ', $item->supplierSerials), 60, "\n", true)) as $serialLine) {
                    $labelLines[] = $serialLine;
                }
            }
            $rowHeight = count($labelLines) * 11 + 6;
            if ($y - $rowHeight < self::MARGIN + 80) {
                $writer->addPage();
                $y = $height - self::MARGIN - 10;
            }
            $writer->text($cols['qty'] + 2, $y, (string) $item->quantity, 9);
            foreach ($labelLines as $i => $line) {
                $writer->text($cols['label'], $y - $i * 11, $line, $i === 0 ? 9 : 8, false, $i > 0);
            }
            $price = $this->money((float) $item->unitPrice) . ($item->pricingMode === \App\Domain\Subrental\SubrentalPricingMode::Daily ? ' / Tag' : ' pauschal');
            $writer->text($cols['price'], $y, $price, 9);
            $writer->textRight($cols['total'] - 2, $y, $this->money($view->lineTotal), 9);
            $y -= $rowHeight;
            $writer->line(self::MARGIN, $y + 4, $width - self::MARGIN, $y + 4, 0.3);
        }

        if ((float) $subrental->extraCosts > 0) {
            $writer->text($cols['label'], $y, $subrental->extraCostsNote ?? 'Nebenkosten', 9);
            $writer->textRight($cols['total'] - 2, $y, $this->money((float) $subrental->extraCosts), 9);
            $y -= 17;
        }
        $writer->text($cols['label'], $y, 'Gesamt netto (vorbehaltlich Ihrer Bestätigung)', 9.5, true);
        $writer->textRight($cols['total'] - 2, $y, $this->money($entry->plannedCost), 9.5, true);
        $writer->setFontRole($previousRole);
        $y -= 30;

        if ($subrental->directBilling && $organizer !== null) {
            $writer->text(self::MARGIN, $y, 'Rechnung bitte direkt an:', 10, true);
            $y -= self::LINE + 1;
            foreach (array_filter([$organizer->displayName(), $organizer->street, $organizer->addressLine2, trim($organizer->postalCode . ' ' . $organizer->city)]) as $line) {
                $writer->text(self::MARGIN, $y, (string) $line, 10);
                $y -= self::LINE;
            }
            $writer->text(self::MARGIN, $y, 'Bitte ' . $subrental->subrentalNumber . ' auf der Rechnung angeben.', 9, false, true);
            $y -= self::LINE + 10;
        }

        if ($subrental->note !== null && trim($subrental->note) !== '') {
            $writer->text(self::MARGIN, $y, 'Anmerkung:', 10, true);
            $y -= self::LINE;
            foreach (explode("\n", wordwrap(str_replace("\r", '', $subrental->note), 95, "\n", true)) as $line) {
                if ($y < self::MARGIN) {
                    $writer->addPage();
                    $y = $height - self::MARGIN - 10;
                }
                $writer->text(self::MARGIN, $y, $line, 9.5);
                $y -= 12;
            }
        }

        $footer = implode(' · ', array_filter([$company->name, $company->phone, $company->email, $company->website]));
        if ($footer !== '') {
            $writer->text(self::MARGIN, self::MARGIN - 15, $footer, 7.5, false, false, '0.4 0.4 0.4');
        }

        return $writer->output();
    }

    private function money(float $amount): string
    {
        return number_format($amount, 2, ',', '.') . ' €';
    }

    private function logoJpeg(CompanySettings $company): ?string
    {
        if ($company->logoFilename === null || !extension_loaded('gd')) {
            return null;
        }
        $path = $this->fileStorage->absolutePath('company', $company->logoFilename);
        $data = is_file($path) ? @file_get_contents($path) : false;
        $source = $data !== false && $data !== '' ? @imagecreatefromstring($data) : false;
        if ($source === false) {
            return null;
        }
        $canvas = imagecreatetruecolor(imagesx($source), imagesy($source));
        imagefilledrectangle($canvas, 0, 0, imagesx($source), imagesy($source), imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $source, 0, 0, 0, 0, imagesx($source), imagesy($source));
        ob_start();
        imagejpeg($canvas, null, 88);
        $jpeg = ob_get_clean();

        return $jpeg !== false && $jpeg !== '' ? $jpeg : null;
    }

    /** @return array{0: float, 1: float} */
    private function fit(string $jpeg, float $maxWidth, float $maxHeight): array
    {
        $size = @getimagesizefromstring($jpeg);
        if ($size === false || $size[0] <= 0 || $size[1] <= 0) {
            return [$maxWidth, $maxHeight];
        }
        $scale = min($maxWidth / $size[0], $maxHeight / $size[1]);

        return [$size[0] * $scale, $size[1] * $scale];
    }
}
