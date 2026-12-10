<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Settings\PdfLayout\InfoBlockSettings;
use App\Domain\Settings\PdfLayout\PdfDocumentType;
use App\Domain\Settings\PdfLayout\PdfLayoutElementPosition;
use App\Domain\Settings\PdfLayout\PdfLayoutSettings;
use App\Domain\Settings\PdfLayout\PdfLayoutSettingsRepositoryInterface;
use PDO;

final class MariadbPdfLayoutSettingsRepository implements PdfLayoutSettingsRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function getForDocumentType(PdfDocumentType $type): PdfLayoutSettings
    {
        $stmt = $this->pdo->prepare('SELECT * FROM pdf_layout_elements WHERE document_type = :document_type');
        $stmt->execute(['document_type' => $type->value]);

        $positions = [];
        $hidden = [];
        foreach ($stmt->fetchAll() as $row) {
            if ($row['hidden'] !== null) {
                $hidden[$row['element_key']] = (bool) $row['hidden'];
            }
            if ($row['x_mm'] === null || $row['y_mm'] === null) {
                continue; // only the visibility was changed
            }
            $positions[$row['element_key']] = new PdfLayoutElementPosition(
                xMm: (float) $row['x_mm'],
                yMm: (float) $row['y_mm'],
                widthMm: $row['width_mm'] !== null ? (float) $row['width_mm'] : null,
                fontSize: $row['font_size'] !== null ? (float) $row['font_size'] : null,
            );
        }

        return new PdfLayoutSettings($positions, $this->infoBlock($type), $hidden);
    }

    private function infoBlock(PdfDocumentType $type): InfoBlockSettings
    {
        $stmt = $this->pdo->prepare('SELECT * FROM pdf_info_blocks WHERE document_type = :document_type');
        $stmt->execute(['document_type' => $type->value]);
        $row = $stmt->fetch();
        if ($row === false) {
            return new InfoBlockSettings();
        }

        $lines = null;
        if ($row['lines_json'] !== null) {
            $decoded = json_decode((string) $row['lines_json'], true);
            $lines = is_array($decoded) ? array_values(array_map('strval', $decoded)) : null;
        }

        return new InfoBlockSettings(
            lines: $lines,
            style: $row['style'] === InfoBlockSettings::STYLE_TABLE ? InfoBlockSettings::STYLE_TABLE : InfoBlockSettings::STYLE_LINES,
            heading: $row['heading'] !== null && $row['heading'] !== '' ? (string) $row['heading'] : null,
            numberInTitle: (bool) $row['number_in_title'],
        );
    }

    public function saveInfoBlock(PdfDocumentType $type, InfoBlockSettings $infoBlock): void
    {
        if ($infoBlock->isDefault()) {
            $this->pdo->prepare('DELETE FROM pdf_info_blocks WHERE document_type = :document_type')
                ->execute(['document_type' => $type->value]);

            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO pdf_info_blocks (document_type, lines_json, style, heading, number_in_title, updated_at) ' .
            'VALUES (:document_type, :lines_json, :style, :heading, :number_in_title, NOW()) ' .
            'ON DUPLICATE KEY UPDATE lines_json = VALUES(lines_json), style = VALUES(style), heading = VALUES(heading), ' .
            'number_in_title = VALUES(number_in_title), updated_at = NOW()'
        );
        $stmt->execute([
            'document_type' => $type->value,
            'lines_json' => $infoBlock->lines !== null ? json_encode($infoBlock->lines, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
            'style' => $infoBlock->style,
            'heading' => $infoBlock->heading,
            'number_in_title' => $infoBlock->numberInTitle ? 1 : 0,
        ]);
    }

    public function saveForDocumentType(PdfDocumentType $type, array $positions, array $hidden = [], ?array $scopeKeys = null): void
    {
        // Vollständiger Ersatz: zuerst alle bisherigen Zeilen dieses
        // Dokumenttyps (bzw. der Blöcke in $scopeKeys, z. B. nur die der
        // Folgeseiten) löschen, damit ein im Editor zurückgesetzter Block
        // auch wirklich wieder auf die Default-Logik des *PdfGenerator
        // zurückfällt, statt mit seiner alten Position liegen zu bleiben.
        if ($scopeKeys === null) {
            $delete = $this->pdo->prepare('DELETE FROM pdf_layout_elements WHERE document_type = ?');
            $delete->execute([$type->value]);
        } elseif ($scopeKeys !== []) {
            $delete = $this->pdo->prepare(
                'DELETE FROM pdf_layout_elements WHERE document_type = ? AND element_key IN (' . implode(', ', array_fill(0, count($scopeKeys), '?')) . ')'
            );
            $delete->execute(array_merge([$type->value], array_values($scopeKeys)));
        }

        $keys = array_unique(array_merge(array_keys($positions), array_keys($hidden)));
        if ($keys === []) {
            return;
        }

        $insert = $this->pdo->prepare(
            'INSERT INTO pdf_layout_elements (document_type, element_key, x_mm, y_mm, width_mm, font_size, hidden, updated_at) ' .
            'VALUES (:document_type, :element_key, :x_mm, :y_mm, :width_mm, :font_size, :hidden, NOW())'
        );

        foreach ($keys as $elementKey) {
            $position = $positions[$elementKey] ?? null;
            $insert->execute([
                'document_type' => $type->value,
                'element_key' => $elementKey,
                'x_mm' => $position?->xMm,
                'y_mm' => $position?->yMm,
                'width_mm' => $position?->widthMm,
                'font_size' => $position?->fontSize,
                'hidden' => array_key_exists($elementKey, $hidden) ? ($hidden[$elementKey] ? 1 : 0) : null,
            ]);
        }
    }

    public function resetElement(PdfDocumentType $type, string $elementKey): void
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM pdf_layout_elements WHERE document_type = :document_type AND element_key = :element_key'
        );
        $stmt->execute(['document_type' => $type->value, 'element_key' => $elementKey]);
    }
}
