<?php
/**
 * Print view of the inventory count log (browser print / "save as PDF").
 *
 * @var \App\Application\InventoryCount\Query\InventoryCountDetail $detail
 */

use App\Domain\InventoryCount\InventoryCountItemCategory as Category;
use App\Domain\InventoryCount\InventoryUnitSnapshot;
use function App\Infrastructure\Http\e;

$count = $detail->count;
$counts = $detail->counts();
$cutoff = $detail->cutoff();
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Inventurprotokoll <?= e($count->warehouseName) ?> – <?= e($count->startedAt->format('d.m.Y')) ?></title>
<style>
    body { font-family: system-ui, -apple-system, "Segoe UI", sans-serif; font-size: 11pt; color: #111; margin: 2rem; }
    h1 { font-size: 16pt; margin: 0 0 .25rem; }
    h2 { font-size: 12pt; margin: 1.5rem 0 .4rem; page-break-after: avoid; }
    .meta { color: #444; margin: 0 0 1rem; }
    table { width: 100%; border-collapse: collapse; margin-bottom: .5rem; }
    th, td { text-align: left; padding: .25rem .4rem; border-bottom: 1px solid #ddd; vertical-align: top; }
    th { font-size: 9pt; text-transform: uppercase; color: #555; }
    td.mono { font-family: ui-monospace, Menlo, monospace; white-space: nowrap; }
    .summary td { border: 0; padding: .1rem .6rem .1rem 0; }
    .signature { margin-top: 3rem; display: flex; gap: 4rem; }
    .signature div { border-top: 1px solid #333; padding-top: .25rem; min-width: 14rem; font-size: 9pt; }
    @media print { body { margin: 0; } .no-print { display: none; } tr { page-break-inside: avoid; } }
</style>
</head>
<body>
<p class="no-print"><button type="button" onclick="window.print()">Drucken / als PDF speichern</button></p>
<h1>Inventurprotokoll: <?= e($count->warehouseName) ?></h1>
<p class="meta">
    Status: <?= e($count->status->label()) ?> ·
    gestartet <?= e($count->startedAt->format('d.m.Y H:i')) ?><?= $count->startedByName !== null ? ' von ' . e($count->startedByName) : '' ?>
    <?php if ($count->closedAt !== null): ?> · beendet <?= e($count->closedAt->format('d.m.Y H:i')) ?><?= $count->closedByName !== null ? ' von ' . e($count->closedByName) : '' ?><?php endif; ?>
    · <?= $detail->scanCount ?> Scans<?= $detail->scannerNames !== [] ? ' durch ' . e(implode(', ', $detail->scannerNames)) : '' ?>
    <?php if ($count->note !== null): ?><br><?= e($count->note) ?><?php endif; ?>
    <?php if ($detail->live): ?><br><strong>Zwischenstand – die Inventur ist noch nicht abgeschlossen.</strong><?php endif; ?>
</p>

<table class="summary">
    <?php foreach (Category::ordered() as $category): ?>
        <tr><td><?= e($category->label()) ?></td><td><strong><?= $counts[$category->value] ?></strong></td></tr>
    <?php endforeach; ?>
</table>

<?php foreach (Category::ordered() as $category): ?>
    <?php $items = $detail->itemsIn($category); if ($items === []) { continue; } ?>
    <h2><?= e($category->label()) ?> (<?= count($items) ?>)</h2>
    <table>
        <thead><tr><th>Inventarnummer/Code</th><th>Artikel</th><th>Hinweis</th><th>Erledigt</th></tr></thead>
        <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td class="mono"><?= e($item->code) ?></td>
                    <td><?= e($item->articleLabel ?? '') ?></td>
                    <td>
                        <?php if ($category === Category::WrongLocation): ?>Soll-Lager: <?= e($item->expectedWarehouseName ?? '?') ?><?php endif; ?>
                        <?= e(InventoryUnitSnapshot::absenceLabel($item->absenceReason)) ?>
                        <?php if ($category === Category::Missing): ?>zuletzt gesehen <?= $item->lastSeenAt !== null ? e($item->lastSeenAt->format('d.m.Y')) : 'nie' ?><?= $item->isStale($cutoff) ? ' (über ' . $count->notSeenMonths . ' Monate)' : '' ?><?php endif; ?>
                    </td>
                    <td><?= e((string) $item->resolution) ?><?= $item->resolvedAt !== null ? ' ' . e($item->resolvedAt->format('d.m.Y')) : '' ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endforeach; ?>

<div class="signature">
    <div>Datum, Unterschrift Erfasser</div>
    <div>Datum, Unterschrift Verantwortliche/r</div>
</div>
</body>
</html>
