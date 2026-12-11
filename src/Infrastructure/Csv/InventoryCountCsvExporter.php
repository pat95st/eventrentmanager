<?php

declare(strict_types=1);

namespace App\Infrastructure\Csv;

use App\Application\InventoryCount\Query\InventoryCountDetail;
use App\Domain\InventoryCount\InventoryUnitSnapshot;

/**
 * Inventory count log as CSV (one row per unit/code of the reconciliation).
 * Like DepreciationCsvExporter: semicolon, German decimal comma, UTF-8 with BOM.
 */
final class InventoryCountCsvExporter
{
    public function generate(InventoryCountDetail $detail): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('CSV-Ausgabestream konnte nicht geöffnet werden.');
        }
        fwrite($handle, "\xEF\xBB\xBF");

        $count = $detail->count;
        fputcsv($handle, ['Inventur', $count->warehouseName], ';');
        fputcsv($handle, ['Gestartet', $count->startedAt->format('d.m.Y H:i'), $count->startedByName ?? ''], ';');
        fputcsv($handle, ['Status', $count->status->label(), $count->closedAt?->format('d.m.Y H:i') ?? '', $count->closedByName ?? ''], ';');
        fputcsv($handle, ['Scans', (string) $detail->scanCount, implode(', ', $detail->scannerNames)], ';');
        fputcsv($handle, [], ';');
        fputcsv($handle, ['Kategorie', 'Inventarnummer/Code', 'Artikel', 'Soll-Lager', 'Zuletzt gesehen', 'Seit ' . $count->notSeenMonths . ' Monaten nicht gesehen', 'Hinweis', 'Erledigt', 'Erledigt am', 'Erledigt von'], ';');

        $cutoff = $detail->cutoff();
        foreach ($detail->items as $item) {
            fputcsv($handle, [
                $item->category->label(),
                $item->code,
                $item->articleLabel ?? '',
                $item->expectedWarehouseName ?? '',
                $item->lastSeenAt?->format('d.m.Y') ?? '',
                $item->isStale($cutoff) ? 'ja' : '',
                InventoryUnitSnapshot::absenceLabel($item->absenceReason),
                $item->resolution ?? '',
                $item->resolvedAt?->format('d.m.Y H:i') ?? '',
                $item->resolvedByName ?? '',
            ], ';');
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv === false ? '' : $csv;
    }
}
