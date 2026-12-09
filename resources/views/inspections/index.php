<?php
/** @var string $query */
/** @var bool $notFound */
/** @var list<array{inventoryNumberId: string, number: string, articleId: string, articleLabel: string, state: \App\Application\Inspection\UnitInspectionState}> $rows */
/** @var array<string, \App\Domain\Inspection\InspectionType> $types */
/** @var \App\Domain\Inspection\InspectionProvider[] $providers */
/** @var string $typeFilter */
/** @var string $statusFilter */
/** @var string $providerFilter */
/** @var string $search */
/** @var list<array{inspection: \App\Domain\Inspection\Inspection, inventoryNumber: string, articleLabel: string}> $recent */

use App\Domain\Inspection\InspectionStatus;
use function App\Infrastructure\Http\e;

$providerNames = [];
foreach ($providers as $provider) {
    $providerNames[$provider->id] = $provider->name;
}
$inputClass = 'rounded-md border border-slate-300 px-3 py-1.5 text-sm dark:border-slate-700';
?>
<div class="mb-6">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Prüfungen</h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">Inventurnummer eingeben oder den Barcode scannen, um ein Gerät zu prüfen. Darunter stehen alle fälligen, abgelaufenen und nicht bestandenen Prüfungen.</p>
</div>

<form method="get" action="/pruefungen" class="mb-6 space-y-3 rounded-lg border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
    <label for="nummer" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Inventurnummer</label>
    <div class="flex flex-wrap gap-2">
        <input id="nummer" name="nummer" value="<?= e($query) ?>" required autofocus autocomplete="off" placeholder="z. B. THO-PLM-0012"
               class="min-w-0 flex-1 rounded-md border px-3 py-2 font-mono text-sm uppercase focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 <?= $notFound ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?>"
               style="flex-basis:14rem">
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Gerät öffnen</button>
    </div>
    <?php if ($notFound): ?>
        <p class="text-sm text-red-600 dark:text-red-400" role="alert">Zur Inventurnummer „<?= e($query) ?>“ wurde kein Gerät gefunden.</p>
    <?php endif; ?>
</form>

<form method="get" action="/pruefungen" class="mb-3 flex flex-wrap items-end gap-2">
    <label class="text-xs text-slate-500 dark:text-slate-400">Prüfungstyp<br>
        <select name="typ" class="<?= $inputClass ?>">
            <option value="">Alle Typen</option>
            <?php foreach ($types as $type): ?>
                <option value="<?= e($type->id) ?>" <?= $typeFilter === $type->id ? 'selected' : '' ?>><?= e($type->name) ?><?= $type->isActive ? '' : ' (deaktiviert)' ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="text-xs text-slate-500 dark:text-slate-400">Status<br>
        <select name="status" class="<?= $inputClass ?>">
            <option value="offen" <?= $statusFilter === 'offen' ? 'selected' : '' ?>>Handlungsbedarf</option>
            <option value="alle" <?= $statusFilter === 'alle' ? 'selected' : '' ?>>Alle</option>
            <?php foreach (InspectionStatus::all() as $statusOption): ?>
                <option value="<?= e($statusOption->value) ?>" <?= $statusFilter === $statusOption->value ? 'selected' : '' ?>><?= e($statusOption->label()) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="text-xs text-slate-500 dark:text-slate-400">Dienstleister (letzte Prüfung)<br>
        <select name="dienstleister" class="<?= $inputClass ?>">
            <option value="">Alle</option>
            <?php foreach ($providers as $provider): ?>
                <option value="<?= e($provider->id) ?>" <?= $providerFilter === $provider->id ? 'selected' : '' ?>><?= e($provider->name) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="text-xs text-slate-500 dark:text-slate-400">Suche<br>
        <input name="suche" value="<?= e($search) ?>" placeholder="Nummer oder Artikel" class="<?= $inputClass ?>" style="width:12rem">
    </label>
    <button type="submit" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Filtern</button>
    <a href="/pruefungen" class="rounded-md px-3 py-1.5 text-sm text-slate-500 hover:underline dark:text-slate-400">Zurücksetzen</a>
</form>

<section aria-labelledby="faelligkeiten-titel" class="mb-8">
    <h2 id="faelligkeiten-titel" class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">Fälligkeiten (<?= count($rows) ?>)</h2>
    <div class="overflow-hidden rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <?php if ($rows === []): ?>
            <p class="py-10 text-center text-sm text-slate-500 dark:text-slate-400">Keine Geräte für diese Auswahl.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm" style="min-width:720px" data-responsive>
                    <thead class="bg-slate-50 text-xs font-medium uppercase tracking-wide text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                        <tr>
                            <th data-priority="2" class="whitespace-nowrap px-4 py-2.5">Inventurnummer</th>
                            <th data-priority="3" class="whitespace-nowrap px-4 py-2.5">Gerät</th>
                            <th class="whitespace-nowrap px-4 py-2.5">Prüfung</th>
                            <th data-priority="1" class="whitespace-nowrap px-4 py-2.5">Status</th>
                            <th class="whitespace-nowrap px-4 py-2.5">Fällig am</th>
                            <th data-priority="4" class="whitespace-nowrap px-4 py-2.5">Zuletzt geprüft</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <?php foreach ($rows as $row): ?>
                            <?php $state = $row['state']; $link = '/inventurnummern/' . $row['inventoryNumberId'] . '/pruefungen?typ=' . $state->type->id; ?>
                            <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800" data-row-link="<?= e($link) ?>">
                                <td class="whitespace-nowrap px-4 py-2.5"><a href="<?= e($link) ?>" class="font-mono text-xs font-medium text-brand-700 hover:underline dark:text-brand-400"><?= e($row['number']) ?></a></td>
                                <td class="px-4 py-2.5 text-slate-700 dark:text-slate-300" style="min-width:12rem"><?= e($row['articleLabel']) ?></td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-slate-700 dark:text-slate-300"><?= e($state->type->name) ?></td>
                                <td class="whitespace-nowrap px-4 py-2.5">
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium <?= $state->status->badgeClasses() ?>"><?= e($state->status->label()) ?></span>
                                    <?php if ($state->activeRelease !== null): ?><span class="ml-1 text-xs text-amber-700 dark:text-amber-400" title="<?= e($state->activeRelease->reason) ?>">freigegeben <?= e($state->activeRelease->describe()) ?></span><?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-slate-600 dark:text-slate-400"><?= $state->dueDate() !== null ? e($state->dueDate()->format('d.m.Y')) : '–' ?></td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-slate-600 dark:text-slate-400">
                                    <?= $state->latest !== null ? e($state->latest->inspectedAt->format('d.m.Y')) : '–' ?>
                                    <?php if ($state->latest?->providerId !== null): ?> · <?= e($providerNames[$state->latest->providerId] ?? '') ?><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<section aria-labelledby="pruefungen-titel">
    <h2 id="pruefungen-titel" class="mb-1 text-sm font-semibold text-slate-700 dark:text-slate-300">Zuletzt erfasste Prüfungen</h2>
    <p class="mb-2 text-xs text-slate-500 dark:text-slate-400">Die letzten <?= count($recent) ?> Prüfungen<?= $search !== '' ? ' zu „' . e($search) . '“' : '' ?>, neueste zuerst.</p>
    <div class="overflow-hidden rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <?php if ($recent === []): ?>
            <p class="py-10 text-center text-sm text-slate-500 dark:text-slate-400">Keine Prüfungen gefunden.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm" style="min-width:720px" data-responsive>
                    <thead class="bg-slate-50 text-xs font-medium uppercase tracking-wide text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                        <tr>
                            <th class="whitespace-nowrap px-4 py-2.5">Geprüft am</th>
                            <th data-priority="2" class="whitespace-nowrap px-4 py-2.5">Inventurnummer</th>
                            <th data-priority="3" class="whitespace-nowrap px-4 py-2.5">Gerät</th>
                            <th class="whitespace-nowrap px-4 py-2.5">Prüfung</th>
                            <th data-priority="1" class="whitespace-nowrap px-4 py-2.5">Ergebnis</th>
                            <th class="whitespace-nowrap px-4 py-2.5">Prüfer</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <?php foreach ($recent as $entry): ?>
                            <?php $inspection = $entry['inspection']; $link = '/inventurnummern/' . $inspection->inventoryNumberId . '/pruefungen#pruefung-' . $inspection->id; ?>
                            <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800" data-row-link="<?= e($link) ?>">
                                <td class="whitespace-nowrap px-4 py-2.5 text-slate-700 dark:text-slate-300"><?= e($inspection->inspectedAt->format('d.m.Y')) ?></td>
                                <td class="whitespace-nowrap px-4 py-2.5"><a href="<?= e($link) ?>" class="font-mono text-xs font-medium text-brand-700 hover:underline dark:text-brand-400"><?= e($entry['inventoryNumber']) ?></a></td>
                                <td class="px-4 py-2.5 text-slate-700 dark:text-slate-300" style="min-width:12rem"><?= e($entry['articleLabel']) ?></td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-slate-700 dark:text-slate-300"><?= e($types[$inspection->inspectionTypeId]->name ?? '–') ?></td>
                                <td class="whitespace-nowrap px-4 py-2.5">
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium <?= $inspection->passed ? InspectionStatus::Valid->badgeClasses() : InspectionStatus::Failed->badgeClasses() ?>"><?= $inspection->passed ? 'bestanden' : 'nicht bestanden' ?></span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-slate-600 dark:text-slate-400">
                                    <?= e($inspection->providerId !== null ? ($providerNames[$inspection->providerId] ?? 'Dienstleister') . ($inspection->inspectorName !== null ? ' (' . $inspection->inspectorName . ')' : '') : ($inspection->inspectorName ?? '–')) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>
