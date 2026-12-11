<?php
/**
 * @var \App\Domain\InventoryCount\InventoryCount[] $counts
 * @var string|null $status
 * @var int $page
 * @var int $pageSize
 * @var int $totalCount
 * @var int $totalPages
 * @var string $paginationBaseUrl
 * @var array<string, string> $paginationQuery
 * @var \App\Domain\Warehouse\Warehouse[] $warehouses
 * @var int $defaultMonths
 * @var bool $isAdmin
 */

use App\Infrastructure\Http\Csrf;
use function App\Infrastructure\Http\e;

$csrf = Csrf::token();
$input = 'mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-900';
$label = 'block text-xs font-medium text-slate-600 dark:text-slate-400';
$statusClasses = [
    'offen' => 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-300 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-700',
    'abgeschlossen' => 'bg-emerald-50 text-emerald-800 ring-1 ring-inset ring-emerald-300 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-700',
    'abgebrochen' => 'bg-slate-100 text-slate-700 ring-1 ring-inset ring-slate-300 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-600',
];
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Inventur</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">Bestandsaufnahme je Lager per Barcode-Scanner, mit Soll-Ist-Abgleich.</p>
    </div>
    <a href="/inventuren/lange-nicht-gesehen" class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">Lange nicht gesehen</a>
</div>

<div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
    <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 lg:col-span-2">
        <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Neue Inventur starten</h2>
        <?php if ($warehouses === []): ?>
            <p class="text-sm text-slate-500 dark:text-slate-400">Es ist noch kein Lager angelegt. Bitte zuerst unter <a href="/lagerorte" class="text-brand-700 hover:underline dark:text-brand-400">Lagerorte</a> ein Lager anlegen.</p>
        <?php else: ?>
            <form method="post" action="/inventuren" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <div>
                    <label for="ic-warehouse" class="<?= $label ?>">Lager</label>
                    <select id="ic-warehouse" name="warehouse_id" required class="<?= $input ?>">
                        <?php foreach ($warehouses as $warehouse): ?>
                            <option value="<?= e($warehouse->id) ?>"><?= e($warehouse->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="ic-months" class="<?= $label ?>">„Nicht gesehen“ ab (Monate)</label>
                    <input id="ic-months" type="number" name="not_seen_months" min="1" max="120" value="<?= $defaultMonths ?>" class="<?= $input ?>">
                </div>
                <div class="sm:col-span-2">
                    <label for="ic-note" class="<?= $label ?>">Notiz (optional)</label>
                    <input id="ic-note" type="text" name="note" maxlength="500" placeholder="z. B. Jahresinventur 2026" class="<?= $input ?>">
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Inventur starten und erfassen</button>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <div class="rounded-lg border border-slate-200 bg-white p-4 text-sm text-slate-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400">
        <h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">So funktioniert es</h2>
        <ol class="list-decimal space-y-1 pl-5">
            <li>Inventur für ein Lager starten.</li>
            <li>Auf dem Handy (am besten als installierte App) die Etiketten scannen – mit Kamera oder Hand-Scanner. Mehrere Personen können gleichzeitig erfassen.</li>
            <li>Ohne Netz werden Scans auf dem Gerät gespeichert und später übertragen.</li>
            <li>Abschließen: Der Soll-Ist-Abgleich wird festgeschrieben. Fehlende Exemplare können als verloren ausgebucht werden (Abgang in der AfA).</li>
        </ol>
        <?php if ($isAdmin): ?>
            <form method="post" action="/einstellungen/inventur" class="mt-4 flex items-end gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <div>
                    <label for="ic-default-months" class="<?= $label ?>">Vorgabe „nicht gesehen“ (Monate)</label>
                    <input id="ic-default-months" type="number" name="default_not_seen_months" min="1" max="120" value="<?= $defaultMonths ?>" class="<?= $input ?>">
                </div>
                <button type="submit" class="rounded-md border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Speichern</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="mb-3 flex flex-wrap gap-2 text-sm">
    <?php foreach (['' => 'Alle', 'offen' => 'Offen', 'abgeschlossen' => 'Abgeschlossen', 'abgebrochen' => 'Abgebrochen'] as $value => $text): ?>
        <a href="/inventuren<?= $value !== '' ? '?status=' . e($value) : '' ?>"
           class="rounded-md px-3 py-1.5 <?= ($status ?? '') === $value ? 'bg-brand-50 text-brand-700 dark:bg-brand-950/40 dark:text-brand-400' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800' ?>"><?= e($text) ?></a>
    <?php endforeach; ?>
</div>

<div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <table class="w-full text-sm" data-responsive>
        <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
            <tr>
                <th class="px-4 py-2 text-left">Lager</th>
                <th class="px-4 py-2 text-left">Gestartet</th>
                <th data-priority="2" class="px-4 py-2 text-left">Abgeschlossen</th>
                <th class="px-4 py-2 text-left">Status</th>
                <th data-priority="3" class="px-4 py-2 text-left">Notiz</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <?php if ($counts === []): ?>
                <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400 dark:text-slate-500">Noch keine Inventur.</td></tr>
            <?php endif; ?>
            <?php foreach ($counts as $count): ?>
                <?php $href = '/inventuren/' . $count->id . ($count->isOpen() ? '/erfassen' : ''); ?>
                <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800" data-row-link="<?= e($href) ?>">
                    <td class="px-4 py-2"><a href="<?= e($href) ?>" class="font-medium text-brand-700 hover:underline dark:text-brand-400"><?= e($count->warehouseName) ?></a></td>
                    <td class="whitespace-nowrap px-4 py-2 text-slate-600 dark:text-slate-400"><?= e($count->startedAt->format('d.m.Y H:i')) ?><span class="block text-xs text-slate-400 dark:text-slate-500"><?= e($count->startedByName ?? '') ?></span></td>
                    <td class="whitespace-nowrap px-4 py-2 text-slate-600 dark:text-slate-400"><?= $count->closedAt !== null ? e($count->closedAt->format('d.m.Y H:i')) : '–' ?></td>
                    <td class="px-4 py-2"><span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium <?= $statusClasses[$count->status->value] ?>"><?= e($count->status->label()) ?></span></td>
                    <td class="px-4 py-2 text-slate-600 dark:text-slate-400"><?= e($count->note ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php if ($totalPages > 1): ?>
    <?php require __DIR__ . '/../partials/pagination.php'; ?>
<?php endif; ?>
