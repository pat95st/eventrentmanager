<?php
/**
 * Scan page of an open inventory count (PWA, phone). See public/assets/js/inventory-scan.js.
 *
 * @var \App\Application\InventoryCount\Query\InventoryScanSheet $sheet
 */

use App\Infrastructure\Http\Csrf;
use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\t;

$count = $sheet->count;
$csrf = Csrf::token();
$config = [
    'countId' => $count->id,
    'scanUrl' => '/inventuren/' . $count->id . '/scans',
    'stateUrl' => '/inventuren/' . $count->id . '/stand',
    'scanned' => (object) $sheet->scanned,
    'unknownCount' => $sheet->unknownCount,
    'camera' => [
        'buttonId' => 'camera-scan-button',
        'dialogId' => 'camera-scan-dialog',
        'videoId' => 'camera-scan-video',
        'flashId' => 'camera-scan-flash',
        'errorId' => 'camera-scan-error',
        'cancelId' => 'camera-scan-cancel',
        'messages' => [
            'permission' => t('rentals.checklist.camera_error_permission'),
            'noCamera' => t('rentals.checklist.camera_error_no_camera'),
            'insecure' => t('rentals.checklist.camera_error_insecure'),
            'generic' => t('rentals.checklist.camera_error_generic'),
        ],
    ],
];
?>

<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
    <div>
        <a href="/inventuren" class="text-sm text-slate-500 hover:underline dark:text-slate-400">&larr; Inventur</a>
        <h1 class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100">Erfassen: <?= e($count->warehouseName) ?></h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">Gestartet am <?= e($count->startedAt->format('d.m.Y H:i')) ?><?= $count->note !== null ? ' · ' . e($count->note) : '' ?></p>
    </div>
    <a href="/inventuren/<?= e($count->id) ?>" class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">Abgleich &amp; Abschluss</a>
</div>

<div class="mb-4 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
    <form id="inventory-scan-form" class="flex gap-2" autocomplete="off" data-offline-capable>
        <input id="inventory-scan-input" type="text" inputmode="text" autocapitalize="characters" autofocus
               placeholder="Barcode scannen oder Inventarnummer eingeben"
               class="w-full rounded-md border border-slate-300 px-3 py-2 font-mono text-base focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-900">
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">OK</button>
        <button type="button" id="camera-scan-button" class="rounded-md border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800" title="Mit der Kamera scannen">Kamera</button>
    </form>
    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm">
        <span class="text-slate-700 dark:text-slate-300">
            <strong id="inventory-found-count">0</strong> von <?= count($sheet->expected) ?> Soll-Exemplaren erfasst
            · <span id="inventory-extra-count">0</span> weitere/unbekannte
        </span>
        <span id="inventory-sync-status" class="text-xs text-slate-500 dark:text-slate-400"></span>
    </div>
    <p id="inventory-sync-error" class="mt-3 hidden rounded-md bg-red-50 px-3 py-2 text-sm text-red-800 ring-1 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-800"></p>
    <button type="button" id="inventory-discard-queue" class="mt-2 hidden text-xs font-medium text-red-700 hover:underline dark:text-red-400">Nicht übernommene Scans auf diesem Gerät verwerfen</button>
</div>

<div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
    <div class="rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <h2 class="border-b border-slate-200 px-3 py-2 text-sm font-semibold text-slate-700 dark:border-slate-800 dark:text-slate-300">Zuletzt gescannt</h2>
        <ul id="inventory-recent" class="divide-y divide-slate-100 dark:divide-slate-800"></ul>
    </div>

    <div class="rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between gap-2 border-b border-slate-200 px-3 py-2 dark:border-slate-800">
            <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300">Soll-Liste (<?= count($sheet->expected) ?>)</h2>
            <label class="flex items-center gap-2 text-xs text-slate-600 dark:text-slate-400">
                <input type="checkbox" id="inventory-only-missing" class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-slate-600">
                nur noch offene
            </label>
        </div>
        <?php if ($sheet->expected === []): ?>
            <p class="px-3 py-4 text-sm text-slate-500 dark:text-slate-400">Diesem Lager ist noch kein Exemplar zugeordnet. Gescannte Exemplare ohne Soll-Lager können beim Abschluss diesem Lager zugeordnet werden.</p>
        <?php endif; ?>
        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
            <?php foreach ($sheet->expected as $unit): ?>
                <li class="flex items-start justify-between gap-3 px-3 py-2" data-unit-id="<?= e($unit->id) ?>" data-number="<?= e(strtoupper($unit->number)) ?>">
                    <div>
                        <span class="font-mono text-sm text-slate-800 dark:text-slate-200"><?= e($unit->number) ?></span>
                        <span class="block text-xs text-slate-500 dark:text-slate-400"><?= e($unit->articleLabel) ?><?php $absence = $unit->absenceReason(); ?><?= $absence !== null ? ' · ' . e(\App\Domain\InventoryCount\InventoryUnitSnapshot::absenceLabel($absence)) : '' ?></span>
                    </div>
                    <span data-role="state" class="text-xs text-slate-400 dark:text-slate-500">offen</span>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>

<dialog id="camera-scan-dialog" class="modal-panel w-full max-w-md rounded-lg border border-slate-200 p-0 backdrop:bg-black/40 dark:border-slate-700 dark:bg-slate-900">
    <div class="p-4">
        <h3 class="mb-3 text-sm font-semibold text-slate-800 dark:text-slate-200">Mit der Kamera scannen</h3>
        <div class="relative overflow-hidden rounded-md bg-black">
            <video id="camera-scan-video" class="w-full" autoplay playsinline muted></video>
            <div id="camera-scan-flash" class="pointer-events-none absolute inset-0 hidden border-4 border-emerald-400"></div>
        </div>
        <p id="camera-scan-error" class="mt-3 hidden rounded-md bg-red-50 px-3 py-2 text-xs text-red-800 ring-1 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-800"></p>
        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Die Kamera bleibt an: einfach ein Etikett nach dem anderen ins Bild halten.</p>
        <div class="mt-4 flex justify-end">
            <button type="button" id="camera-scan-cancel" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Fertig</button>
        </div>
    </div>
</dialog>

<script>
    window.INVENTORY_SCAN_CONFIG = <?= json_encode($config, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<script src="/assets/js/barcode-scanner.js" defer></script>
<script src="/assets/js/inventory-scan.js?v=<?= (string) (@filemtime(dirname(__DIR__, 3) . '/public/assets/js/inventory-scan.js') ?: 1) ?>" defer></script>
