<?php
/** @var \App\Application\Article\Query\InventoryNumberContext $context */
/** @var \App\Application\Inspection\UnitInspectionState[] $states */
/** @var array<string, \App\Domain\Inspection\InspectionType> $types */
/** @var \App\Domain\Inspection\Inspection[] $history */
/** @var array<string, \App\Domain\Inspection\InspectionAttachment[]> $attachments */
/** @var array<string, \App\Domain\Inspection\InspectionType> $recordable */
/** @var \App\Domain\Inspection\InspectionType|null $selectedType */
/** @var int|null $defaultInterval */
/** @var \App\Domain\Inspection\Inspection|null $editing */
/** @var array<string, string> $errors */
/** @var array<string, mixed> $old */
/** @var \App\Domain\Inspection\InspectionProvider[] $providers */
/** @var \App\Domain\Inspection\InspectionRegulation[] $regulations */
/** @var \App\Domain\Inspection\InspectionRelease[] $releases */
/** @var array<string, string> $releaseUserNames */
/** @var \App\Domain\Rma\Rma[] $rmas */
/** @var bool $canManage */
/** @var bool $canRelease */
/** @var string $currentUserName */

use App\Domain\Article\ArticleDisplayName;
use App\Domain\Inspection\InspectionFieldType;
use App\Domain\Inspection\InspectionGate;
use App\Domain\Inspection\InspectionReleaseScope;
use App\Domain\Inspection\InspectionStatus;
use App\Domain\Inspection\InspectionType;
use function App\Infrastructure\Http\e;

$unit = $context->inventoryNumber;
$article = $context->article;
$protectionClass = $article->protectionClass;
$basePath = '/inventurnummern/' . $unit->id . '/pruefungen';
$csrf = \App\Infrastructure\Http\Csrf::token();

$providerNames = [];
foreach ($providers as $provider) {
    $providerNames[$provider->id] = $provider->name;
}
$regulationsById = [];
foreach ($regulations as $regulation) {
    $regulationsById[$regulation->id] = $regulation;
}

$old = is_array($old) ? $old : [];
$oldValues = isset($old['values']) && is_array($old['values']) ? $old['values'] : null;
$val = static fn (string $key, ?string $fallback = null): string => isset($old[$key]) && is_scalar($old[$key]) ? (string) $old[$key] : ($fallback ?? '');
$fieldValue = static function (string $fieldId) use ($oldValues, $editing): string {
    if ($oldValues !== null) {
        return (string) ($oldValues[$fieldId] ?? '');
    }

    return (string) ($editing?->valueForField($fieldId)?->value ?? '');
};
$inspectorMode = $val('inspector_mode', $editing?->providerId !== null ? 'provider' : 'internal');
$resultValue = $val('result', $editing !== null ? ($editing->passed ? 'passed' : 'failed') : 'passed');
$inputClass = 'mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700';
$errorClass = 'mt-1 w-full rounded-md border border-red-400 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-red-600';
$regulationLabels = static function (InspectionType $type) use ($regulationsById): string {
    return implode(', ', array_map(static fn ($id) => $regulationsById[$id]->code ?? '', $type->regulationIds));
};
$userName = static fn (?string $id) => $id !== null ? ($releaseUserNames[$id] ?? '–') : '–';
?>

<div class="mb-6">
    <?php if ($canManage): ?>
        <a href="/artikel/<?= e($article->id) ?>" class="text-sm text-slate-500 hover:underline dark:text-slate-400">&larr; <?= e(ArticleDisplayName::of($article, $context->manufacturer)) ?></a>
    <?php else: ?>
        <a href="/pruefungen" class="text-sm text-slate-500 hover:underline dark:text-slate-400">&larr; Anderes Gerät prüfen</a>
    <?php endif; ?>
    <h1 class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100">Prüfungen</h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">Inventurnummer <span class="font-mono"><?= e($unit->number) ?></span></p>
    <dl class="mt-3 grid grid-cols-2 gap-3 rounded-lg border border-slate-200 bg-white p-4 text-sm sm:grid-cols-4 dark:border-slate-800 dark:bg-slate-900">
        <div class="col-span-2">
            <dt class="text-xs text-slate-400 dark:text-slate-500">Gerät</dt>
            <dd class="font-medium text-slate-800 dark:text-slate-200"><?= e(ArticleDisplayName::of($article, $context->manufacturer)) ?></dd>
        </div>
        <div>
            <dt class="text-xs text-slate-400 dark:text-slate-500">Schutzklasse</dt>
            <dd class="text-slate-800 dark:text-slate-200"><?= $protectionClass !== null ? e($protectionClass->label()) : '–' ?></dd>
        </div>
        <div>
            <dt class="text-xs text-slate-400 dark:text-slate-500">Angeschafft</dt>
            <dd class="text-slate-800 dark:text-slate-200"><?= $unit->acquisitionDate !== null ? e($unit->acquisitionDate->format('d.m.Y')) : '–' ?></dd>
        </div>
    </dl>
</div>

<!-- Status per assigned inspection type -->
<section class="mb-6" aria-labelledby="pruefstatus-titel">
    <h2 id="pruefstatus-titel" class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">Prüfstatus</h2>
    <?php if ($states === []): ?>
        <p class="rounded-lg border border-dashed border-slate-300 bg-white px-4 py-6 text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">
            Diesem Artikel sind keine Prüfungen zugeordnet<?= $canManage ? ' (Zuordnung im Artikel unter „Prüfungen“)' : '' ?>. Erfasste Prüfungen bleiben trotzdem erhalten.
        </p>
    <?php else: ?>
        <div class="space-y-3">
            <?php foreach ($states as $state): ?>
                <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-sm font-semibold text-slate-800 dark:text-slate-200"><?= e($state->type->name) ?></p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                <?= e(InspectionType::formatInterval($state->intervalMonths)) ?><?php if ($regulationLabels($state->type) !== ''): ?> · <?= e($regulationLabels($state->type)) ?><?php endif; ?>
                            </p>
                            <p class="mt-2 text-sm">
                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium <?= $state->status->badgeClasses() ?>"><?= e($state->status->label()) ?></span>
                                <?php if ($state->dueDate() !== null): ?><span class="ml-2 text-xs text-slate-500 dark:text-slate-400">fällig am <?= e($state->dueDate()->format('d.m.Y')) ?></span><?php endif; ?>
                                <?php if ($state->latest !== null): ?><span class="ml-2 text-xs text-slate-500 dark:text-slate-400">zuletzt geprüft am <?= e($state->latest->inspectedAt->format('d.m.Y')) ?></span><?php endif; ?>
                            </p>
                            <?php if ($state->blocksIssue()): ?>
                                <p class="mt-2 text-xs font-medium text-red-700 dark:text-red-400">Für die Ausgabe gesperrt (<?= e($state->issue?->label() ?? '') ?>).</p>
                            <?php elseif ($state->gate === InspectionGate::WARN && $state->activeRelease === null): ?>
                                <p class="mt-2 text-xs text-amber-700 dark:text-amber-400">Bei der Ausgabe ist eine Bestätigung nötig (<?= e($state->issue?->label() ?? '') ?>).</p>
                            <?php endif; ?>
                            <?php if ($state->activeRelease !== null): ?>
                                <p class="mt-2 text-xs text-amber-700 dark:text-amber-400">Sperre aufgehoben <?= e($state->activeRelease->describe()) ?> von <?= e($userName($state->activeRelease->releasedByUserId)) ?>: „<?= e($state->activeRelease->reason) ?>“</p>
                            <?php endif; ?>
                        </div>
                        <?php if (isset($recordable[$state->type->id]) && $editing === null): ?>
                            <a href="<?= e($basePath) ?>?typ=<?= e($state->type->id) ?>#erfassen" class="rounded-md border border-brand-300 px-3 py-1.5 text-xs font-medium text-brand-700 hover:bg-brand-50 dark:border-brand-700 dark:text-brand-300 dark:hover:bg-slate-800">Prüfung erfassen</a>
                        <?php endif; ?>
                    </div>

                    <?php if ($canRelease && $state->gate !== InspectionGate::NONE && $state->activeRelease === null): ?>
                        <details class="mt-3 rounded-md border <?= $state->issue?->value === 'failed' ? 'border-red-300 bg-red-50 dark:border-red-800 dark:bg-red-950/30' : 'border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/30' ?> p-3">
                            <summary class="cursor-pointer text-xs font-medium <?= $state->issue?->value === 'failed' ? 'text-red-800 dark:text-red-300' : 'text-amber-800 dark:text-amber-300' ?>">Sperre aufheben (Administrator)</summary>
                            <form method="post" action="<?= e($basePath) ?>/freigabe" class="mt-3 space-y-2" data-confirm-key="inspections.release" data-confirm="<?= e($state->issue?->value === 'failed' ? 'Achtung: Die letzte Prüfung wurde NICHT bestanden. Das Gerät wirklich trotzdem für die Ausgabe freigeben?' : 'Das Gerät ohne gültige Prüfung für die Ausgabe freigeben?') ?>" data-confirm-style="danger">
                                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                <input type="hidden" name="inspection_type_id" value="<?= e($state->type->id) ?>">
                                <?php if ($state->issue?->value === 'failed'): ?>
                                    <p class="text-xs font-semibold text-red-700 dark:text-red-300">Die letzte Prüfung wurde nicht bestanden. Eine Freigabe ist nur in begründeten Ausnahmefällen zulässig.</p>
                                <?php endif; ?>
                                <div class="flex flex-wrap gap-3">
                                    <label class="flex items-center gap-1.5 text-sm text-slate-700 dark:text-slate-300"><input type="radio" name="scope" value="<?= e(InspectionReleaseScope::UntilDate->value) ?>" checked> bis</label>
                                    <input type="date" name="valid_until" min="<?= e((new DateTimeImmutable('today'))->format('Y-m-d')) ?>" class="rounded-md border border-slate-300 px-2 py-1 text-sm dark:border-slate-700">
                                    <label class="flex items-center gap-1.5 text-sm text-slate-700 dark:text-slate-300"><input type="radio" name="scope" value="<?= e(InspectionReleaseScope::UntilNextInspection->value) ?>"> bis zur nächsten Prüfung</label>
                                </div>
                                <textarea name="reason" rows="2" required placeholder="Begründung (Pflicht)" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm dark:border-slate-700"></textarea>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Eine Freigabe nur für eine bestimmte Vermietung ist direkt auf deren Ausgabeseite möglich.</p>
                                <button type="submit" class="rounded-md bg-red-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-red-700">Freigeben</button>
                            </form>
                        </details>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
    <div class="space-y-4 lg:col-span-2">
        <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300">Verlauf</h2>
        <?php if ($history === []): ?>
            <div class="rounded-lg border border-dashed border-slate-300 bg-white py-12 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">
                Für diese Inventurnummer wurde noch keine Prüfung erfasst.
            </div>
        <?php endif; ?>

        <?php foreach ($history as $inspection): ?>
            <?php $type = $types[$inspection->inspectionTypeId] ?? null; $violations = $inspection->violations(); ?>
            <div id="pruefung-<?= e($inspection->id) ?>" class="rounded-lg border <?= $editing?->id === $inspection->id ? 'border-brand-300 ring-1 ring-brand-200 dark:border-brand-600 dark:ring-brand-800' : 'border-slate-200 dark:border-slate-800' ?> bg-white p-4 dark:bg-slate-900">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <p class="text-sm font-semibold text-slate-900 dark:text-slate-100"><?= e($type?->name ?? 'Prüfung') ?> am <?= e($inspection->inspectedAt->format('d.m.Y')) ?></p>
                        <p class="mt-1">
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium <?= $inspection->passed ? InspectionStatus::Valid->badgeClasses() : InspectionStatus::Failed->badgeClasses() ?>"><?= $inspection->passed ? 'bestanden' : 'nicht bestanden' ?></span>
                        </p>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                            <?= $inspection->validUntil() !== null ? 'Gültig bis ' . e($inspection->validUntil()->format('d.m.Y')) . ' (' . e(InspectionType::formatInterval($inspection->intervalMonths)) . ')' : 'ohne festes Intervall' ?>
                            <?php if ($inspection->providerId !== null): ?> · Dienstleister: <?= e($providerNames[$inspection->providerId] ?? '–') ?><?php endif; ?>
                            <?php if ($inspection->inspectorName !== null): ?> · Prüfer: <?= e($inspection->inspectorName) ?><?php endif; ?>
                        </p>
                    </div>
                    <?php if ($canManage): ?>
                        <div class="flex items-center gap-3 text-xs">
                            <a href="<?= e($basePath) ?>/<?= e($inspection->id) ?>/bearbeiten#erfassen" class="font-medium text-brand-700 hover:underline dark:text-brand-400">Bearbeiten</a>
                            <form method="post" action="<?= e($basePath) ?>/<?= e($inspection->id) ?>/loeschen" data-confirm-key="inspections.delete" data-confirm="Diese Prüfung samt Anhängen wirklich löschen?" data-confirm-style="danger">
                                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                <button type="submit" class="font-medium text-red-600 hover:underline dark:text-red-400">Löschen</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>

                <?php $shownValues = array_filter($inspection->values, static fn ($v) => $v->value !== null && $v->value !== ''); ?>
                <?php if ($shownValues !== []): ?>
                    <dl class="mt-3 grid grid-cols-1 gap-2 text-xs sm:grid-cols-2">
                        <?php foreach ($shownValues as $value): ?>
                            <?php $violation = $value->violation(); ?>
                            <div>
                                <dt class="text-slate-400 dark:text-slate-500"><?= e($value->label) ?><?php if ($value->limitsDescription() !== ''): ?> <span class="text-slate-400">(<?= e($value->limitsDescription()) ?>)</span><?php endif; ?></dt>
                                <dd class="font-mono <?= $violation !== null ? 'font-semibold text-red-600 dark:text-red-400' : 'text-slate-700 dark:text-slate-300' ?>"><?= e($value->displayValue()) ?><?= $violation !== null ? ' ⚠' : '' ?></dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                <?php endif; ?>

                <?php if ($violations !== []): ?>
                    <ul class="mt-2 space-y-0.5">
                        <?php foreach ($violations as $violation): ?>
                            <li class="text-xs text-red-600 dark:text-red-400">⚠ <?= e($violation) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($inspection->overrideReason !== null): ?>
                    <p class="mt-2 text-xs text-amber-700 dark:text-amber-400">Trotz Grenzwertverletzung als bestanden gewertet: <?= e($inspection->overrideReason) ?></p>
                <?php endif; ?>
                <?php if ($inspection->notes !== null): ?>
                    <p class="mt-3 whitespace-pre-line text-sm text-slate-600 dark:text-slate-400"><?= e($inspection->notes) ?></p>
                <?php endif; ?>

                <?php $files = $attachments[$inspection->id] ?? []; ?>
                <?php if ($files !== []): ?>
                    <ul class="mt-3 space-y-1 border-t border-slate-100 pt-2 text-xs dark:border-slate-800">
                        <?php foreach ($files as $file): ?>
                            <li class="flex flex-wrap items-center gap-2">
                                <a href="/pruefungen/anhaenge/<?= e($file->id) ?>" class="font-medium text-brand-700 hover:underline dark:text-brand-400">📎 <?= e($file->originalFilename) ?></a>
                                <span class="text-slate-400"><?= e($file->humanReadableSize()) ?></span>
                                <?php if ($canManage): ?>
                                    <form method="post" action="/pruefungen/anhaenge/<?= e($file->id) ?>/loeschen" data-confirm-key="inspections.attachment.delete" data-confirm="Diesen Anhang wirklich löschen?" data-confirm-style="danger">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                        <button type="submit" class="text-red-600 hover:underline dark:text-red-400">entfernen</button>
                                    </form>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($canManage || ($type !== null && isset($recordable[$type->id]))): ?>
                    <form method="post" action="/pruefungen/<?= e($inspection->id) ?>/anhaenge" enctype="multipart/form-data" class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <input type="file" name="attachments[]" multiple accept="application/pdf,image/*" class="text-xs">
                        <button type="submit" class="rounded-md border border-slate-300 px-2 py-1 font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Anhang hochladen</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <?php if ($releases !== []): ?>
            <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">Freigaben durch Administratoren</h2>
                <ul class="divide-y divide-slate-100 text-xs dark:divide-slate-800">
                    <?php foreach ($releases as $release): ?>
                        <li class="py-2">
                            <span class="font-medium text-slate-800 dark:text-slate-200"><?= e($types[$release->inspectionTypeId]->name ?? 'Prüfung') ?></span>
                            · <?= e($release->releasedAt->format('d.m.Y H:i')) ?> · <?= e($userName($release->releasedByUserId)) ?> · <?= e($release->scope->label()) ?><?= $release->validUntil !== null ? ' (' . e($release->validUntil->format('d.m.Y')) . ')' : '' ?>
                            <p class="text-slate-600 dark:text-slate-400">„<?= e($release->reason) ?>“</p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">RMA-Einsätze</h2>
            <?php if ($rmas === []): ?>
                <p class="text-sm text-slate-500 dark:text-slate-400">Keine RMA-Einsätze für dieses Gerät.</p>
            <?php else: ?>
                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    <?php foreach ($rmas as $rma): ?>
                        <li class="py-2 text-sm">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-medium text-slate-800 dark:text-slate-200"><?= e($rma->kind->label()) ?></span>
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300"><?= e($rma->status()->label()) ?></span>
                                <span class="text-xs text-slate-500 dark:text-slate-400"><?= $rma->sentAt !== null ? 'ab ' . e($rma->sentAt->format('d.m.Y')) : 'angelegt ' . e($rma->createdAt->format('d.m.Y')) ?><?= $rma->returnedAt !== null ? ' · zurück ' . e($rma->returnedAt->format('d.m.Y')) : '' ?></span>
                            </div>
                            <?php if ($rma->reason !== null && $rma->reason !== ''): ?><p class="text-xs text-slate-600 dark:text-slate-400">Grund: <?= e($rma->reason) ?></p><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <!-- Recording form -->
    <div id="erfassen" class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <?php if ($selectedType === null): ?>
            <h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">Prüfung erfassen</h2>
            <p class="text-sm text-slate-500 dark:text-slate-400">Du hast für keinen Prüfungstyp das nötige Prüfrecht. Die Prüfrechte vergibt ein Administrator in der Benutzerverwaltung.</p>
        <?php else: ?>
            <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300"><?= $editing !== null ? 'Prüfung bearbeiten' : 'Neue Prüfung' ?></h2>
            <?php if ($editing === null && count($recordable) > 1): ?>
                <div class="mb-4 flex flex-wrap gap-1.5">
                    <?php foreach ($recordable as $recordableType): ?>
                        <a href="<?= e($basePath) ?>?typ=<?= e($recordableType->id) ?>#erfassen" class="rounded-full px-3 py-1 text-xs font-medium <?= $recordableType->id === $selectedType->id ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700' ?>"><?= e($recordableType->name) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <p class="mb-3 text-xs text-slate-500 dark:text-slate-400">
                <strong class="text-slate-700 dark:text-slate-300"><?= e($selectedType->name) ?></strong><?php if ($regulationLabels($selectedType) !== ''): ?> nach <?= e($regulationLabels($selectedType)) ?><?php endif; ?>
            </p>

            <form method="post" action="<?= e($editing !== null ? $basePath . '/' . $editing->id : $basePath) ?>" enctype="multipart/form-data" class="space-y-4" id="inspection-form">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="inspection_type_id" value="<?= e($selectedType->id) ?>">

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Prüfdatum</label>
                        <input type="date" name="inspected_at" max="<?= e((new DateTimeImmutable('today'))->format('Y-m-d')) ?>" value="<?= e($val('inspected_at', $editing?->inspectedAt->format('Y-m-d') ?? (new DateTimeImmutable('today'))->format('Y-m-d'))) ?>" class="<?= isset($errors['inspectedAt']) ? $errorClass : $inputClass ?>">
                        <?php if (isset($errors['inspectedAt'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['inspectedAt']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Intervall (Monate)</label>
                        <input type="number" min="1" max="240" name="interval_months" value="<?= e($val('interval_months', $editing !== null && $editing->intervalMonths !== null ? (string) $editing->intervalMonths : ($defaultInterval !== null ? (string) $defaultInterval : ''))) ?>" placeholder="<?= $defaultInterval === null ? 'ohne' : '' ?>" class="<?= isset($errors['intervalMonths']) ? $errorClass : $inputClass ?>">
                        <?php if (isset($errors['intervalMonths'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['intervalMonths']) ?></p><?php endif; ?>
                    </div>
                </div>

                <fieldset>
                    <legend class="block text-xs font-medium text-slate-600 dark:text-slate-400">Geprüft durch</legend>
                    <div class="mt-1 flex flex-wrap gap-4 text-sm text-slate-700 dark:text-slate-300">
                        <label class="flex items-center gap-1.5"><input type="radio" name="inspector_mode" value="internal" <?= $inspectorMode !== 'provider' ? 'checked' : '' ?> data-inspector-mode> intern</label>
                        <label class="flex items-center gap-1.5"><input type="radio" name="inspector_mode" value="provider" <?= $inspectorMode === 'provider' ? 'checked' : '' ?> data-inspector-mode> Prüfdienstleister</label>
                    </div>
                    <div data-provider-fields class="<?= $inspectorMode === 'provider' ? '' : 'hidden' ?> mt-2">
                        <select name="provider_id" class="<?= isset($errors['providerId']) ? $errorClass : $inputClass ?>">
                            <option value="">Bitte wählen …</option>
                            <?php foreach ($providers as $provider): ?>
                                <?php $selectedProvider = $val('provider_id', $editing?->providerId ?? '') === $provider->id; ?>
                                <?php if (!$provider->isActive && !$selectedProvider) { continue; } ?>
                                <option value="<?= e($provider->id) ?>" <?= $selectedProvider ? 'selected' : '' ?>><?= e($provider->name) ?><?= in_array($selectedType->id, $provider->inspectionTypeIds, true) ? '' : ' (für diesen Typ nicht hinterlegt)' ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['providerId'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['providerId']) ?></p><?php endif; ?>
                    </div>
                    <div class="mt-2">
                        <label class="block text-xs text-slate-500 dark:text-slate-400">Name des Prüfers</label>
                        <?php if ($canManage): ?>
                            <input type="text" name="inspector_name" value="<?= e($val('inspector_name', $editing?->inspectorName ?? $currentUserName)) ?>" class="<?= $inputClass ?>">
                        <?php else: ?>
                            <input type="text" name="inspector_name" value="<?= e($val('inspector_name', $editing?->providerId !== null ? ($editing->inspectorName ?? '') : $currentUserName)) ?>" class="<?= $inputClass ?>" data-own-name="<?= e($currentUserName) ?>">
                            <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">Bei interner Prüfung wirst du automatisch als Prüfer eingetragen.</p>
                        <?php endif; ?>
                    </div>
                </fieldset>

                <div class="border-t border-slate-100 pt-4 dark:border-slate-800">
                    <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Prüfwerte</h3>
                    <div class="space-y-3">
                        <?php $shownFields = 0; ?>
                        <?php foreach ($selectedType->activeFields() as $field): ?>
                            <?php if (!$field->appliesTo($protectionClass)) { continue; } ?>
                            <?php
                            $shownFields++;
                            $limits = $field->limitsFor($protectionClass);
                            $key = 'field_' . $field->id;
                            $current = $fieldValue($field->id);
                            $hint = $field->fieldType === InspectionFieldType::Number
                                ? \App\Domain\Inspection\InspectionField::describe($limits['min'], $limits['max'], $field->unit)
                                : ($field->fieldType === InspectionFieldType::Boolean && $field->expectedBool !== null ? 'erwartet: ' . ($field->expectedBool ? 'Ja' : 'Nein') : '');
                            if ($protectionClass === null && $field->protectionClasses !== []) {
                                $hint .= ($hint !== '' ? ' · ' : '') . 'nur ' . implode('/', array_map(static fn ($c) => 'SK ' . $c->value, $field->protectionClasses));
                            }
                            ?>
                            <div data-inspection-field data-type="<?= e($field->fieldType->value) ?>" data-min="<?= e($limits['min'] ?? '') ?>" data-max="<?= e($limits['max'] ?? '') ?>" data-expected="<?= $field->expectedBool === null ? '' : ($field->expectedBool ? '1' : '0') ?>">
                                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">
                                    <?= e($field->label) ?><?= $field->unit !== null && $field->fieldType === InspectionFieldType::Number ? ' (' . e($field->unit) . ')' : '' ?><?= $field->isRequired ? ' *' : '' ?>
                                </label>
                                <?php if ($field->fieldType === InspectionFieldType::Boolean): ?>
                                    <div class="mt-1 flex gap-4 text-sm text-slate-700 dark:text-slate-300">
                                        <label class="flex items-center gap-1.5"><input type="radio" name="values[<?= e($field->id) ?>]" value="1" <?= $current === '1' ? 'checked' : '' ?> <?= $field->isRequired ? 'required' : '' ?>> Ja</label>
                                        <label class="flex items-center gap-1.5"><input type="radio" name="values[<?= e($field->id) ?>]" value="0" <?= $current === '0' ? 'checked' : '' ?>> Nein</label>
                                        <?php if (!$field->isRequired): ?><label class="flex items-center gap-1.5"><input type="radio" name="values[<?= e($field->id) ?>]" value="" <?= $current === '' ? 'checked' : '' ?>> –</label><?php endif; ?>
                                    </div>
                                <?php elseif ($field->fieldType === InspectionFieldType::Number): ?>
                                    <input type="text" inputmode="decimal" name="values[<?= e($field->id) ?>]" value="<?= e(str_replace('.', ',', $current)) ?>" <?= $field->isRequired ? 'required' : '' ?> class="<?= isset($errors[$key]) ? $errorClass : $inputClass ?>">
                                <?php else: ?>
                                    <input type="text" name="values[<?= e($field->id) ?>]" value="<?= e($current) ?>" maxlength="1000" <?= $field->isRequired ? 'required' : '' ?> class="<?= isset($errors[$key]) ? $errorClass : $inputClass ?>">
                                <?php endif; ?>
                                <?php if (isset($errors[$key])): ?>
                                    <p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors[$key]) ?></p>
                                <?php elseif ($hint !== ''): ?>
                                    <p class="mt-1 text-xs text-slate-400 dark:text-slate-500"><?= e($hint) ?></p>
                                <?php endif; ?>
                                <p class="mt-1 hidden text-xs font-medium text-red-600 dark:text-red-400" data-violation>⚠ Grenzwert verletzt</p>
                            </div>
                        <?php endforeach; ?>
                        <?php if ($shownFields === 0): ?>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Für diesen Prüfungstyp sind keine Prüfwerte hinterlegt.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <fieldset class="border-t border-slate-100 pt-4 dark:border-slate-800">
                    <legend class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Ergebnis</legend>
                    <div class="flex flex-wrap gap-4 text-sm text-slate-700 dark:text-slate-300">
                        <label class="flex items-center gap-1.5"><input type="radio" name="result" value="passed" <?= $resultValue !== 'failed' ? 'checked' : '' ?> data-result> bestanden</label>
                        <label class="flex items-center gap-1.5"><input type="radio" name="result" value="failed" <?= $resultValue === 'failed' ? 'checked' : '' ?> data-result> nicht bestanden</label>
                    </div>
                    <p class="mt-2 hidden rounded-md bg-red-50 px-3 py-2 text-xs text-red-700 ring-1 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-800" data-violation-summary>Mindestens ein Grenzwert ist verletzt – „nicht bestanden“ wurde vorausgewählt.</p>
                    <div data-override class="<?= isset($errors['overrideReason']) || $val('override_reason', $editing?->overrideReason ?? '') !== '' ? '' : 'hidden' ?> mt-2">
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Begründung, warum die Prüfung trotz Grenzwertverletzung bestanden ist *</label>
                        <textarea name="override_reason" rows="2" class="<?= isset($errors['overrideReason']) ? $errorClass : $inputClass ?>"><?= e($val('override_reason', $editing?->overrideReason ?? '')) ?></textarea>
                        <?php if (isset($errors['overrideReason'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['overrideReason']) ?></p><?php endif; ?>
                    </div>
                    <?php if ($selectedType->onFailBlock || $selectedType->onFailCreateRma || $selectedType->onFailNotify): ?>
                        <p class="mt-2 text-xs text-slate-400 dark:text-slate-500">Bei „nicht bestanden“:
                            <?= e(implode(', ', array_filter([
                                $selectedType->onFailBlock ? 'Gerät wird für die Ausgabe gesperrt' : null,
                                $selectedType->onFailCreateRma ? 'RMA-Vorgang wird angelegt' : null,
                                $selectedType->onFailNotify ? 'Benachrichtigung wird verschickt' : null,
                            ]))) ?>.
                        </p>
                    <?php endif; ?>
                </fieldset>

                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Notizen</label>
                    <textarea name="notes" rows="3" class="<?= $inputClass ?>"><?= e($val('notes', $editing?->notes ?? '')) ?></textarea>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Anhänge (Prüfbericht, Protokoll, Fotos)</label>
                    <input type="file" name="attachments[]" multiple accept="application/pdf,image/*" class="mt-1 block w-full text-xs">
                </div>

                <div class="form-actions flex items-center gap-3 border-t border-slate-100 pt-4 dark:border-slate-800">
                    <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Speichern</button>
                    <?php if ($editing !== null): ?>
                        <a href="<?= e($basePath) ?>" class="text-sm text-slate-500 hover:underline dark:text-slate-400">Abbrechen</a>
                    <?php endif; ?>
                </div>
            </form>
            <script>
            (function () {
                var form = document.getElementById('inspection-form');
                if (!form) { return; }
                var userTouchedResult = <?= $editing !== null || isset($old['result']) ? 'true' : 'false' ?>;
                function number(v) { v = (v || '').replace(/\s/g, '').replace(',', '.'); return v === '' || isNaN(Number(v)) ? null : Number(v); }
                function evaluate() {
                    var any = false;
                    form.querySelectorAll('[data-inspection-field]').forEach(function (box) {
                        var type = box.getAttribute('data-type');
                        var bad = false;
                        if (type === 'number') {
                            var n = number(box.querySelector('input').value);
                            var min = box.getAttribute('data-min'), max = box.getAttribute('data-max');
                            bad = n !== null && ((min !== '' && n < Number(min)) || (max !== '' && n > Number(max)));
                        } else if (type === 'boolean') {
                            var checked = box.querySelector('input:checked');
                            var expected = box.getAttribute('data-expected');
                            bad = expected !== '' && checked && checked.value !== '' && checked.value !== expected;
                        }
                        box.querySelector('[data-violation]').classList.toggle('hidden', !bad);
                        any = any || bad;
                    });
                    form.querySelector('[data-violation-summary]').classList.toggle('hidden', !any);
                    var passed = form.querySelector('input[name="result"][value="passed"]');
                    var failed = form.querySelector('input[name="result"][value="failed"]');
                    if (any && !userTouchedResult) { failed.checked = true; }
                    form.querySelector('[data-override]').classList.toggle('hidden', !(any && passed.checked));
                }
                form.addEventListener('input', evaluate);
                form.addEventListener('change', function (e) {
                    if (e.target && e.target.hasAttribute('data-result')) { userTouchedResult = true; }
                    if (e.target && e.target.hasAttribute('data-inspector-mode')) {
                        form.querySelector('[data-provider-fields]').classList.toggle('hidden', e.target.value !== 'provider');
                    }
                    evaluate();
                });
                evaluate();
            })();
            </script>
        <?php endif; ?>
    </div>
</div>
