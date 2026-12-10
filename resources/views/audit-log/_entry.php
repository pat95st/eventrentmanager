<?php
/**
 * One row of the global audit log.
 *
 * @var \App\Domain\Audit\AuditEntry $entry
 */

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;

use function App\Infrastructure\Http\e;

$entryUrl = AuditEntityType::url($entry->entityType, $entry->entityId);
$entryName = AuditEntityType::label($entry->entityType) . ($entry->entityLabel !== null ? ' ' . $entry->entityLabel : ($entry->entityType === AuditEntityType::SETTINGS ? ' ' . $entry->entityId : ''));
?>
<div class="text-sm">
    <span class="text-slate-500 dark:text-slate-400"><?= e($entry->occurredAt->format('d.m.Y H:i:s')) ?></span>
    · <?php if ($entryUrl !== null): ?><a href="<?= e($entryUrl) ?>" class="font-medium text-sky-700 hover:underline dark:text-sky-400"><?= e($entryName) ?></a><?php else: ?><span class="font-medium text-slate-900 dark:text-slate-100"><?= e($entryName) ?></span><?php endif; ?>
    <span class="<?= AuditAction::isHighlighted($entry->action) ? 'font-semibold text-amber-800 dark:text-amber-300' : 'text-slate-700 dark:text-slate-300' ?>"><?= e(AuditAction::label($entry->action)) ?></span>
    · <span class="text-slate-600 dark:text-slate-400"><?= e($entry->actorLabel()) ?></span>
    · <span class="text-xs text-slate-500 dark:text-slate-400"><?= e($entry->channelLabel()) ?></span>
    <span class="text-xs text-slate-400 dark:text-slate-500">#<?= $entry->seq ?></span>
</div>
<?php require __DIR__ . '/_changes.php'; ?>
