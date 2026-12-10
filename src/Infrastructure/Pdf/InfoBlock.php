<?php

declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use App\Domain\Customer\Customer;
use App\Domain\Settings\PdfLayout\InfoBlockSettings;
use App\Domain\Settings\PdfLayout\PdfDocumentType;
use DateTimeImmutable;

/**
 * Draws the info block of a document (number, date, period …) as plain
 * lines or as a two-column table, with an optional bold heading (see
 * InfoBlockSettings). The editor preview (pdf-layout-editor.php) mirrors
 * the measures used here.
 */
final class InfoBlock
{
    /** Gap between the label and the value column of the table. */
    public const COLUMN_GAP_PT = 8.0;
    /** Share of the frame width the label column may take at most. */
    public const MAX_LABEL_SHARE = 0.6;

    /** Distance between two baselines: 14 pt as always, more for large fonts. */
    public static function lineStep(float $fontSize): float
    {
        return max(14.0, $fontSize * 1.4);
    }

    /**
     * The lines to print: the own templates, resolved, or the automatic
     * lines of the generator.
     *
     * @param array<string, string|null> $values placeholder => value
     * @param list<string> $automatic
     * @return list<string>
     */
    public static function lines(InfoBlockSettings $settings, PdfDocumentType $type, array $values, array $automatic): array
    {
        if (!$settings->isCustom()) {
            return $automatic;
        }

        return InfoBlockSettings::resolve($settings->lines ?? [], $values, InfoBlockSettings::placeholdersFor($type));
    }

    /**
     * Placeholder values shared by the document types.
     *
     * @return array<string, string|null>
     */
    public static function commonValues(?Customer $customer, ?string $location, ?DateTimeImmutable $start, ?DateTimeImmutable $end, ?string $taxNumber = null, ?string $vatId = null): array
    {
        return [
            'kunde' => $customer?->displayName(),
            'kundennummer' => $customer?->customerNumber,
            'veranstaltungsort' => $location,
            'zeitraum' => $start !== null && $end !== null ? $start->format('d.m.Y') . ' - ' . $end->format('d.m.Y') : null,
            'beginn' => $start?->format('d.m.Y'),
            'ende' => $end?->format('d.m.Y'),
            'steuernummer' => $taxNumber,
            'ust_id' => $vatId,
        ];
    }

    /** "Rechnung" + number when the number follows the title. */
    public static function title(InfoBlockSettings $settings, string $title, ?string $number): string
    {
        $number = trim((string) $number);

        return $settings->numberInTitle && $number !== '' ? $title . ' ' . $number : $title;
    }

    /**
     * Draws heading and lines with the first baseline at $y.
     *
     * @param list<string> $lines
     * @return float baseline of the next line below the block
     */
    public static function draw(
        SimplePdfWriter $writer,
        InfoBlockSettings $settings,
        array $lines,
        float $x,
        float $y,
        float $fontSize,
        ?float $width,
        ?HeaderFrames $frames = null,
    ): float {
        $step = self::lineStep($fontSize);
        $print = static function (float $atX, float $baseline, string $text, bool $bold = false) use ($writer, $fontSize, $frames): void {
            $writer->text($atX, $baseline, $text, $fontSize, $bold);
            $frames?->occupyText($baseline, $fontSize);
        };

        if ($settings->heading !== null) {
            foreach (HeaderFrames::wrapLines($writer, [$settings->heading], $width, $fontSize) as $line) {
                $print($x, $y, $line, true);
                $y -= $step;
            }
            $y -= $step * 0.25;
        }

        if (!$settings->isTable()) {
            foreach (HeaderFrames::wrapLines($writer, $lines, $width, $fontSize) as $line) {
                $print($x, $y, $line);
                $y -= $step;
            }

            return $y;
        }

        $rows = array_map(static fn (string $line) => InfoBlockSettings::splitLabel($line), $lines);
        $labelWidth = 0.0;
        foreach ($rows as [$label]) {
            if ($label !== null) {
                $labelWidth = max($labelWidth, $writer->textWidth($label, $fontSize));
            }
        }
        if ($width !== null) {
            $labelWidth = min($labelWidth, $width * self::MAX_LABEL_SHARE);
        }
        $valueX = $x + $labelWidth + self::COLUMN_GAP_PT;
        $valueWidth = $width !== null ? max(10.0, $width - $labelWidth - self::COLUMN_GAP_PT) : null;

        foreach ($rows as [$label, $value]) {
            if ($label === null) {
                foreach (HeaderFrames::wrapLines($writer, [$value], $width, $fontSize) as $line) {
                    $print($x, $y, $line);
                    $y -= $step;
                }
                continue;
            }
            $labelLines = HeaderFrames::wrapLines($writer, [$label], $width !== null ? $labelWidth : null, $fontSize);
            $valueLines = $value !== '' ? HeaderFrames::wrapLines($writer, [$value], $valueWidth, $fontSize) : [];
            $count = max(count($labelLines), count($valueLines));
            for ($i = 0; $i < $count; $i++) {
                if (isset($labelLines[$i])) {
                    $print($x, $y, $labelLines[$i]);
                }
                if (isset($valueLines[$i])) {
                    $print($valueX, $y, $valueLines[$i]);
                }
                $y -= $step;
            }
        }

        return $y;
    }
}
