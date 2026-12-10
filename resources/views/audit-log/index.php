<?php
/**
 * Global audit log (migration 195).
 *
 * @var \App\Application\Audit\Query\AuditLogPage $page
 * @var \App\Domain\Audit\AuditFilter $filter
 * @var array<string, string> $query active filters
 */

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;
use App\Infrastructure\Http\Csrf;

use function App\Infrastructure\Http\e;

$check = $page->latestCheck;
$inputClass = 'mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100';
$labelClass = 'block text-xs font-medium text-slate-600 dark:text-slate-400';
$filterLink = static fn (array $params): string => '/aenderungsprotokoll?' . http_build_query($params);
?>

<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Änderungsprotokoll</h1>
        <p class="mt-1 max-w-3xl text-sm text-slate-500 dark:text-slate-400">
            Wer hat wann was geändert – an Rechnungen, Rechnungskorrekturen, Fahrten, Benutzern und weiteren protokollierten Daten.
            Einträge können nicht geändert oder gelöscht werden; eine Hash-Kette macht nachträgliche Eingriffe in der Datenbank erkennbar.
            Aufbewahrung: 10 Jahre.
        </p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <form method="post" action="/aenderungsprotokoll/pruefen">
            <input type="hidden" name="csrf_token" value="<?= e(Csrf::token()) ?>">
            <button type="submit" class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">Hash-Kette prüfen</button>
        </form>
        <form method="post" action="/aenderungsprotokoll/export">
            <input type="hidden" name="csrf_token" value="<?= e(Csrf::token()) ?>">
            <?php foreach ($query as $key => $value): ?>
                <input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>">
            <?php endforeach; ?>
            <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700" title="ZIP mit CSV und index.xml (GDPdU) für die Betriebsprüfung, mit den aktuellen Filtern">Exportieren (GDPdU)</button>
        </form>
    </div>
</div>

<?php if ($check !== null): ?>
    <div class="mb-4 rounded-md border px-4 py-3 text-sm <?= $check->ok ? 'border-green-200 bg-green-50 text-green-800 dark:border-green-900 dark:bg-green-950/30 dark:text-green-300' : 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950/30 dark:text-red-300' ?>">
        <span class="font-medium"><?= $check->ok ? 'Letzte Prüfung erfolgreich' : 'Letzte Prüfung fehlgeschlagen' ?></span>
        (<?= e($check->checkedAt->format('d.m.Y H:i')) ?>, <?= $check->triggerSource === 'manual' ? 'von Hand' : 'automatisch' ?>): <?= e($check->message) ?>
    </div>
<?php else: ?>
    <div class="mb-4 rounded-md border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400">
        Die Hash-Kette wurde noch nicht geprüft. Die tägliche Prüfung läuft über <code>bin/audit-log.php</code> (Cron).
    </div>
<?php endif; ?>

<form method="get" action="/aenderungsprotokoll" class="mb-4 grid grid-cols-2 gap-3 rounded-lg border border-slate-200 bg-white p-4 md:grid-cols-4 lg:grid-cols-7 dark:border-slate-800 dark:bg-slate-900">
    <label class="<?= $labelClass ?>">Von
        <input type="date" name="von" value="<?= e($query['von'] ?? '') ?>" class="<?= $inputClass ?>">
    </label>
    <label class="<?= $labelClass ?>">Bis
        <input type="date" name="bis" value="<?= e($query['bis'] ?? '') ?>" class="<?= $inputClass ?>">
    </label>
    <label class="<?= $labelClass ?>">Benutzer
        <select name="benutzer" class="<?= $inputClass ?>">
            <option value="">Alle</option>
            <?php foreach ($page->actors as $actor): ?>
                <option value="<?= e($actor['id']) ?>"<?= ($query['benutzer'] ?? '') === $actor['id'] ? ' selected' : '' ?>><?= e($actor['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="<?= $labelClass ?>">Objekttyp
        <select name="typ" class="<?= $inputClass ?>">
            <option value="">Alle</option>
            <?php foreach (AuditEntityType::options() as $type => $label): ?>
                <option value="<?= e($type) ?>"<?= ($query['typ'] ?? '') === $type ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="<?= $labelClass ?>">Aktion
        <select name="aktion" class="<?= $inputClass ?>">
            <option value="">Alle</option>
            <?php foreach (AuditAction::options() as $action => $label): ?>
                <option value="<?= e($action) ?>"<?= ($query['aktion'] ?? '') === $action ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="<?= $labelClass ?>">Objekt-ID
        <input type="text" name="objekt" value="<?= e($query['objekt'] ?? '') ?>" class="<?= $inputClass ?>">
    </label>
    <div class="flex items-end gap-2">
        <?php if (isset($query['vorgang'])): ?>
            <input type="hidden" name="vorgang" value="<?= e($query['vorgang']) ?>">
        <?php endif; ?>
        <button type="submit" class="rounded-md bg-slate-800 px-4 py-2 text-sm font-medium text-white hover:bg-slate-700 dark:bg-slate-700 dark:hover:bg-slate-600">Filtern</button>
        <?php if ($query !== []): ?>
            <a href="/aenderungsprotokoll" class="px-2 py-2 text-sm text-slate-500 hover:underline dark:text-slate-400">Zurücksetzen</a>
        <?php endif; ?>
    </div>
</form>

<?php if (isset($query['vorgang'])): ?>
    <p class="mb-3 text-sm text-slate-600 dark:text-slate-400">Gefiltert auf einen Vorgang (alle Einträge einer Anfrage bzw. eines Jobs).</p>
<?php endif; ?>

<div class="overflow-hidden rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <?php if ($page->groups === []): ?>
        <p class="py-12 text-center text-sm text-slate-500 dark:text-slate-400">Keine Einträge gefunden.</p>
    <?php else: ?>
        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
            <?php foreach ($page->groups as $group): ?>
                <?php $first = $group->first(); ?>
                <li class="px-4 py-3<?= $group->isHighlighted() ? ' bg-amber-50 dark:bg-amber-950/20' : '' ?>">
                    <?php if (count($group->entries) > 1): ?>
                        <details>
                            <summary class="cursor-pointer text-sm">
                                <span class="text-slate-500 dark:text-slate-400"><?= e($first->occurredAt->format('d.m.Y H:i:s')) ?></span>
                                · <span class="font-medium text-slate-900 dark:text-slate-100"><?= e($group->summary()) ?></span>
                                · <span class="text-slate-600 dark:text-slate-400"><?= e($first->actorLabel()) ?></span>
                                · <span class="text-xs text-slate-500 dark:text-slate-400"><?= e($first->channelLabel()) ?></span>
                                <a href="<?= e($filterLink(['vorgang' => $first->correlationId])) ?>" class="ml-1 text-xs text-sky-700 hover:underline dark:text-sky-400"><?= count($group->entries) ?> Einträge</a>
                            </summary>
                            <ul class="mt-2 space-y-3 border-l-2 border-slate-200 pl-4 dark:border-slate-700">
                                <?php foreach ($group->entries as $entry): ?>
                                    <li><?php require __DIR__ . '/_entry.php'; ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php else: ?>
                        <?php $entry = $first; require __DIR__ . '/_entry.php'; ?>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>

<?php
$pageSize = $page->perPage;
$totalCount = $page->total;
$totalPages = $page->pageCount();
$paginationBaseUrl = '/aenderungsprotokoll';
$paginationQuery = $query;
$page = $page->page;
require __DIR__ . '/../partials/pagination.php';
?>
