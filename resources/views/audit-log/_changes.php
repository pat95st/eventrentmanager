<?php
/**
 * Changes and event details of one audit log entry (technical field names,
 * decision F18; referenced ids with their name snapshot, F21).
 *
 * @var \App\Domain\Audit\AuditEntry $entry
 */

use App\Application\Audit\AuditSanitizer;

use function App\Infrastructure\Http\e;
?>
<?php if ($entry->redactedAt !== null): ?>
    <p class="text-xs italic text-slate-500 dark:text-slate-400">Personenbezogene Werte am <?= e($entry->redactedAt->format('d.m.Y')) ?> geschwärzt.</p>
<?php endif; ?>
<?php if ($entry->changes !== []): ?>
    <table class="mt-1 w-full table-fixed text-left text-xs">
        <colgroup>
            <col style="width: 30%">
            <col style="width: 35%">
            <col style="width: 35%">
        </colgroup>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <?php foreach ($entry->changes as $field => $pair): ?>
                <?php [$old, $new] = is_array($pair) && array_is_list($pair) && count($pair) === 2 ? $pair : [null, $pair]; ?>
                <tr>
                    <td class="break-words py-1 pr-2 font-mono text-slate-600 dark:text-slate-400"><?= e((string) $field) ?></td>
                    <td class="break-words py-1 pr-2 text-slate-500 line-through decoration-slate-300 dark:text-slate-500 dark:decoration-slate-600"><?= e($entry->formatValue($old)) ?></td>
                    <td class="break-words py-1 text-slate-800 dark:text-slate-200">
                        <?= e($entry->formatValue($new)) ?>
                        <?php if ($new === AuditSanitizer::SECRET_PLACEHOLDER || $old === AuditSanitizer::SECRET_PLACEHOLDER): ?>
                            <span class="text-slate-400">(Wert wird nicht protokolliert)</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
<?php if ($entry->context !== []): ?>
    <dl class="mt-1 grid grid-cols-1 gap-x-3 text-xs sm:grid-cols-2">
        <?php foreach ($entry->context as $key => $value): ?>
            <div class="flex gap-2">
                <dt class="font-mono text-slate-500 dark:text-slate-400"><?= e((string) $key) ?>:</dt>
                <dd class="break-all text-slate-700 dark:text-slate-300"><?= e($entry->formatValue($value)) ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
<?php endif; ?>
