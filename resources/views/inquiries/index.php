<?php
/**
 * Internal list of inquiries (Migration 206).
 *
 * @var \App\Domain\Inquiry\Inquiry[] $inquiries
 * @var ?\App\Domain\Inquiry\InquiryStatus $selectedStatus
 * @var int $page
 * @var int $totalPages
 * @var int $newCount
 */

use App\Domain\Inquiry\InquiryStatus;

use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\t;

$badge = [
    InquiryStatus::New->value => 'bg-blue-100 text-blue-700 dark:bg-blue-950/40 dark:text-blue-400',
    InquiryStatus::InProgress->value => 'bg-amber-100 text-amber-700 dark:bg-amber-950/40 dark:text-amber-400',
    InquiryStatus::OfferCreated->value => 'bg-green-100 text-green-700 dark:bg-green-950/40 dark:text-green-400',
    InquiryStatus::Declined->value => 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400',
];
$tab = static fn (bool $active): string => $active
    ? 'rounded-full bg-brand-600 px-3 py-1 text-sm font-medium text-white'
    : 'rounded-full border border-slate-300 px-3 py-1 text-sm text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800';
$url = static fn (?InquiryStatus $status, int $page = 1): string => '/anfragen?' . http_build_query(array_filter(['status' => $status?->value, 'seite' => $page > 1 ? $page : null]));
?>
<div class="mb-6">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100"><?= e(t('inquiries.title')) ?></h1>
    <p class="text-sm text-slate-500 dark:text-slate-400"><?= e(t('inquiries.subtitle')) ?></p>
</div>

<div class="mb-4 flex flex-wrap gap-2">
    <a href="/anfragen" class="<?= $tab($selectedStatus === null) ?>"><?= e(t('inquiries.filter.all')) ?></a>
    <?php foreach (InquiryStatus::cases() as $status): ?>
        <a href="<?= e($url($status)) ?>" class="<?= $tab($selectedStatus === $status) ?>">
            <?= e($status->label()) ?><?= $status === InquiryStatus::New && $newCount > 0 ? ' (' . $newCount . ')' : '' ?>
        </a>
    <?php endforeach; ?>
</div>

<div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <?php if ($inquiries === []): ?>
        <p class="p-6 text-sm text-slate-500 dark:text-slate-400"><?= e(t('inquiries.empty')) ?></p>
    <?php else: ?>
        <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
            <thead class="bg-slate-50 text-left text-xs font-medium uppercase tracking-wide text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
                <tr>
                    <th class="px-4 py-2"><?= e(t('inquiries.col.received')) ?></th>
                    <th class="px-4 py-2"><?= e(t('inquiries.col.name')) ?></th>
                    <th class="px-4 py-2"><?= e(t('inquiries.col.event')) ?></th>
                    <th class="px-4 py-2"><?= e(t('inquiries.col.period')) ?></th>
                    <th class="px-4 py-2"><?= e(t('inquiries.col.source')) ?></th>
                    <th class="px-4 py-2"><?= e(t('inquiries.col.status')) ?></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <?php foreach ($inquiries as $inquiry): ?>
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                        <td class="whitespace-nowrap px-4 py-2 text-slate-500 dark:text-slate-400"><?= e($inquiry->createdAt->format('d.m.Y H:i')) ?></td>
                        <td class="px-4 py-2"><a href="/anfragen/<?= e($inquiry->id) ?>" class="font-medium text-brand-700 hover:underline dark:text-brand-400"><?= e($inquiry->displayName()) ?></a></td>
                        <td class="px-4 py-2 text-slate-700 dark:text-slate-300"><?= e(trim(($inquiry->eventType ?? '') . ($inquiry->eventLocation !== null ? ' · ' . $inquiry->eventLocation : ''), ' ·')) ?></td>
                        <td class="whitespace-nowrap px-4 py-2 text-slate-700 dark:text-slate-300"><?= $inquiry->startDate !== null && $inquiry->endDate !== null ? e($inquiry->startDate->format('d.m.Y') . ' – ' . $inquiry->endDate->format('d.m.Y')) : '–' ?></td>
                        <td class="px-4 py-2 text-slate-500 dark:text-slate-400"><?= e($inquiry->source->label()) ?></td>
                        <td class="px-4 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-medium <?= $badge[$inquiry->status->value] ?>"><?= e($inquiry->status->label()) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php if ($totalPages > 1): ?>
    <div class="mt-4 flex items-center justify-between text-sm">
        <?php if ($page > 1): ?><a href="<?= e($url($selectedStatus, $page - 1)) ?>" class="text-brand-700 hover:underline dark:text-brand-400">← <?= e(t('inquiries.prev')) ?></a><?php else: ?><span></span><?php endif; ?>
        <span class="text-slate-500 dark:text-slate-400"><?= (int) $page ?> / <?= (int) $totalPages ?></span>
        <?php if ($page < $totalPages): ?><a href="<?= e($url($selectedStatus, $page + 1)) ?>" class="text-brand-700 hover:underline dark:text-brand-400"><?= e(t('inquiries.next')) ?> →</a><?php else: ?><span></span><?php endif; ?>
    </div>
<?php endif; ?>
