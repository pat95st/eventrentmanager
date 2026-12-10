<?php
/**
 * "Verlauf" of a record (audit log, migration 195): who changed what and
 * when, grouped per request, newest first. Collapsed by default.
 *
 * @var list<\App\Application\Audit\Query\AuditGroup>|null $auditHistory loaded via AuditHistoryLoader when not given
 * @var string|null $auditEntityType for the link to the global log (only with the permission)
 * @var string|null $auditEntityId
 */

use App\Domain\Audit\AuditAction;
use App\Domain\User\Permission;
use App\Infrastructure\Http\Auth\CurrentUser;

use function App\Infrastructure\Http\e;

$auditEntityType ??= null;
$auditEntityId ??= null;
$auditHistory ??= $auditEntityType !== null && $auditEntityId !== null
    ? \App\Infrastructure\Http\AuditHistoryLoader::load($auditEntityType, $auditEntityId)
    : [];
$auditMayOpenLog = CurrentUser::get()?->has(Permission::Aenderungsprotokoll) ?? false;
?>
<details id="verlauf" class="mt-6 rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <summary class="flex cursor-pointer items-center justify-between gap-3 px-6 py-4 text-sm font-semibold text-slate-700 dark:text-slate-300">
        <span>Verlauf <span class="font-normal text-slate-400">(<?= count($auditHistory) ?>)</span></span>
        <?php if ($auditMayOpenLog && $auditEntityType !== null && $auditEntityId !== null): ?>
            <a href="/aenderungsprotokoll?<?= e(http_build_query(['typ' => $auditEntityType, 'objekt' => $auditEntityId])) ?>" class="text-xs font-normal text-sky-700 hover:underline dark:text-sky-400">im Änderungsprotokoll öffnen</a>
        <?php endif; ?>
    </summary>
    <div class="border-t border-slate-100 px-6 py-4 dark:border-slate-800">
        <?php if ($auditHistory === []): ?>
            <p class="text-sm text-slate-500 dark:text-slate-400">Noch keine Änderungen protokolliert.</p>
        <?php else: ?>
            <ol class="space-y-4">
                <?php foreach ($auditHistory as $group): ?>
                    <?php $first = $group->first(); ?>
                    <li class="<?= $group->isHighlighted() ? 'rounded-md border-l-4 border-amber-400 bg-amber-50 py-2 pl-3 pr-2 dark:border-amber-600 dark:bg-amber-950/30' : 'border-l-4 border-slate-200 pl-3 dark:border-slate-700' ?>">
                        <p class="text-sm text-slate-800 dark:text-slate-200">
                            <span class="font-medium"><?= e(AuditAction::label($group->mainAction())) ?></span>
                            · <?= e($first->actorLabel()) ?>
                        </p>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            <?= e($first->occurredAt->format('d.m.Y H:i:s')) ?> · <?= e($first->channelLabel()) ?>
                        </p>
                        <?php foreach ($group->entries as $entry): ?>
                            <?php if (count($group->entries) > 1 && $entry->action !== $group->mainAction()): ?>
                                <p class="mt-2 text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(AuditAction::label($entry->action)) ?></p>
                            <?php endif; ?>
                            <?php require __DIR__ . '/../audit-log/_changes.php'; ?>
                        <?php endforeach; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </div>
</details>
