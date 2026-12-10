<?php

declare(strict_types=1);

namespace App\Application\Settings\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Exception\ValidationException;
use App\Domain\Settings\PdfLayout\InfoBlockSettings;
use App\Domain\Settings\PdfLayout\PdfDocumentType;
use App\Domain\Settings\PdfLayout\PdfLayoutBlueprint;
use App\Domain\Settings\PdfLayout\PdfLayoutElementPosition;
use App\Domain\Settings\PdfLayout\PdfLayoutSettings;
use App\Domain\Settings\PdfLayout\PdfLayoutSettingsRepositoryInterface;

/**
 * Speichert ALLE im Editor für einen Dokumenttyp gesetzten Block-
 * Positionen in einem Zug (ersetzt den bisherigen Stand vollständig,
 * siehe PdfLayoutSettingsRepositoryInterface::saveForDocumentType) —
 * der Editor sendet beim Speichern immer den kompletten aktuellen
 * Stand aller Blöcke dieses Dokumenttyps, nicht nur den zuletzt
 * gezogenen.
 */
final class UpdatePdfLayoutSettingsHandler implements CommandHandlerInterface
{
    private const MIN_MM = -50.0;
    private const MAX_MM = 500.0;

    public function __construct(private readonly PdfLayoutSettingsRepositoryInterface $repository)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof UpdatePdfLayoutSettings);

        // Keys as the editor sends them (without the "continuation." prefix
        // of the continuation pages).
        $allowedKeys = array_keys(PdfLayoutBlueprint::elementsFor($command->documentType, continuation: $command->continuation));
        $prefix = $command->continuation ? PdfLayoutSettings::CONTINUATION_PREFIX : '';
        $errors = [];
        $positions = [];
        $hidden = [];

        foreach ($command->positions as $elementKey => $raw) {
            if (!in_array($elementKey, $allowedKeys, true) || !is_array($raw)) {
                // Unbekannter/nicht für diesen Dokumenttyp vorgesehener Block
                // -> ignorieren statt Fehler, damit ein veraltetes Editor-
                // Formular im Browser-Tab nicht die ganze Speicherung blockiert.
                continue;
            }

            if (isset($raw['hidden']) && $raw['hidden'] !== '') {
                $hidden[$prefix . $elementKey] = (bool) $raw['hidden'];
            }
            if (!isset($raw['x'], $raw['y'])) {
                continue; // only the visibility was changed
            }

            $x = (float) $raw['x'];
            $y = (float) $raw['y'];

            if ($x < self::MIN_MM || $x > self::MAX_MM || $y < self::MIN_MM || $y > self::MAX_MM) {
                $errors[$elementKey] = 'Position außerhalb des zulässigen Bereichs.';

                continue;
            }

            $width = isset($raw['width']) && $raw['width'] !== '' ? (float) $raw['width'] : null;
            $fontSize = isset($raw['fontSize']) && $raw['fontSize'] !== '' ? (float) $raw['fontSize'] : null;

            if ($fontSize !== null && ($fontSize < 4.0 || $fontSize > 72.0)) {
                $errors[$elementKey] = 'Schriftgröße außerhalb des zulässigen Bereichs.';

                continue;
            }

            $positions[$prefix . $elementKey] = new PdfLayoutElementPosition($x, $y, $width, $fontSize);
        }

        $infoBlock = null;
        if ($command->infoBlock !== null && InfoBlockSettings::supports($command->documentType)) {
            $infoBlock = $this->infoBlock($command->documentType, $command->infoBlock, $errors);
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $this->repository->saveForDocumentType($command->documentType, $positions, $hidden, PdfLayoutBlueprint::allowedKeysFor($command->documentType, $command->continuation));
        if ($infoBlock !== null) {
            $this->repository->saveInfoBlock($command->documentType, $infoBlock);
        }

        return null;
    }

    /**
     * @param array{custom?: bool, lines?: string, style?: string, heading?: string, numberInTitle?: bool} $raw
     * @param array<string, string> $errors
     */
    private function infoBlock(PdfDocumentType $type, array $raw, array &$errors): InfoBlockSettings
    {
        $lines = null;
        if (!empty($raw['custom'])) {
            $lines = [];
            foreach (preg_split('/\R/u', (string) ($raw['lines'] ?? '')) ?: [] as $line) {
                $line = trim($line);
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
            if (count($lines) > InfoBlockSettings::MAX_LINES) {
                $errors['info_lines_text'] = 'Höchstens ' . InfoBlockSettings::MAX_LINES . ' Zeilen.';
            }
            $known = InfoBlockSettings::placeholdersFor($type);
            preg_match_all('/\{([a-z_]+)\}/', implode("\n", $lines), $matches);
            $unknown = array_values(array_unique(array_filter($matches[1], static fn (string $name) => !array_key_exists($name, $known))));
            if ($unknown !== []) {
                $errors['info_lines_text'] = 'Unbekannter Platzhalter: {' . implode('}, {', $unknown) . '}';
            }
        }

        $heading = trim((string) ($raw['heading'] ?? ''));
        if (mb_strlen($heading) > InfoBlockSettings::MAX_HEADING_LENGTH) {
            $errors['info_heading'] = 'Die Überschrift darf höchstens ' . InfoBlockSettings::MAX_HEADING_LENGTH . ' Zeichen lang sein.';
        }

        return new InfoBlockSettings(
            lines: $lines,
            style: ($raw['style'] ?? '') === InfoBlockSettings::STYLE_TABLE ? InfoBlockSettings::STYLE_TABLE : InfoBlockSettings::STYLE_LINES,
            heading: $heading !== '' ? $heading : null,
            numberInTitle: !empty($raw['numberInTitle']) && InfoBlockSettings::supportsNumberInTitle($type),
        );
    }
}
