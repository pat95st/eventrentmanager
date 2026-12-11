<?php
/**
 * Internal detail page of an inquiry (Migration 206): data, requested
 * articles, status, customer assignment and "Angebot erstellen".
 *
 * @var \App\Domain\Inquiry\Inquiry $inquiry
 * @var \App\Domain\Inquiry\InquiryItem[] $items
 * @var ?\App\Domain\Customer\Customer $customer
 * @var \App\Domain\Customer\Customer[] $matches customers with the inquiry's email address
 */

use App\Domain\Inquiry\InquiryStatus;
use App\Infrastructure\Http\Csrf;

use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\renderLiveSearchField;
use function App\Infrastructure\Http\t;

$csrf = Csrf::token();
$button = 'rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800';
$primary = 'rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700';
$card = 'rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900';
$row = static function (string $label, ?string $value): void {
    if ($value === null || trim($value) === '') {
        return;
    }
    echo '<div class="py-1"><dt class="text-xs text-slate-500 dark:text-slate-400">' . e($label) . '</dt><dd class="text-sm text-slate-800 dark:text-slate-200">' . nl2br(e($value)) . '</dd></div>';
};
$address = trim(implode(', ', array_filter([$inquiry->street, trim(($inquiry->postalCode ?? '') . ' ' . ($inquiry->city ?? ''))])));
?>
<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <p class="text-sm"><a href="/anfragen" class="text-brand-700 hover:underline dark:text-brand-400">← <?= e(t('inquiries.title')) ?></a></p>
        <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100"><?= e(t('inquiries.show.heading', ['name' => $inquiry->displayName()])) ?></h1>
        <p class="text-sm text-slate-500 dark:text-slate-400"><?= e(t('inquiries.show.received', ['date' => $inquiry->createdAt->format('d.m.Y H:i'), 'source' => $inquiry->source->label()])) ?></p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <?php if ($inquiry->offerId !== null): ?>
            <a href="/angebote/<?= e($inquiry->offerId) ?>" class="<?= $primary ?>"><?= e(t('inquiries.show.open_offer')) ?></a>
        <?php else: ?>
            <form method="post" action="/anfragen/<?= e($inquiry->id) ?>/angebot">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <button type="submit" class="<?= $primary ?>"><?= e(t('inquiries.show.create_offer')) ?></button>
            </form>
        <?php endif; ?>
        <form method="post" action="/anfragen/<?= e($inquiry->id) ?>/status" class="flex items-center gap-2">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <select name="status" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-900">
                <?php foreach (InquiryStatus::cases() as $status): ?>
                    <?php if ($status === InquiryStatus::OfferCreated && $inquiry->offerId === null) { continue; } ?>
                    <option value="<?= e($status->value) ?>" <?= $inquiry->status === $status ? 'selected' : '' ?>><?= e($status->label()) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="<?= $button ?>"><?= e(t('inquiries.show.set_status')) ?></button>
        </form>
    </div>
</div>

<div class="grid gap-4 lg:grid-cols-2">
    <div class="<?= $card ?>">
        <h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300"><?= e(t('inquiries.show.event')) ?></h2>
        <dl>
            <?php $row(t('inquiries.col.period'), $inquiry->startDate !== null && $inquiry->endDate !== null ? $inquiry->startDate->format('d.m.Y') . ' – ' . $inquiry->endDate->format('d.m.Y') : null); ?>
            <?php $row(t('inquiries.show.event_type'), $inquiry->eventType); ?>
            <?php $row(t('inquiries.show.location'), $inquiry->eventLocation); ?>
            <?php $row(t('inquiries.show.message'), $inquiry->message); ?>
        </dl>
        <?php if ($items !== []): ?>
            <h3 class="mt-3 text-xs font-semibold uppercase tracking-wide text-slate-400 dark:text-slate-500"><?= e(t('inquiries.show.items')) ?></h3>
            <ul class="mt-1 text-sm text-slate-700 dark:text-slate-300">
                <?php foreach ($items as $item): ?>
                    <li><?= (int) $item->quantity ?> × <?php if ($item->articleId !== null): ?><a href="/artikel/<?= e($item->articleId) ?>" class="text-brand-700 hover:underline dark:text-brand-400"><?= e($item->articleName) ?></a><?php else: ?><?= e($item->articleName) ?><?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div class="<?= $card ?>">
        <h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300"><?= e(t('inquiries.show.contact')) ?></h2>
        <dl>
            <?php $row(t('inquiries.show.company'), $inquiry->companyName); ?>
            <?php $row(t('inquiries.col.name'), $inquiry->contactName()); ?>
            <?php $row(t('inquiries.show.email'), $inquiry->email); ?>
            <?php $row(t('inquiries.show.phone'), $inquiry->phone); ?>
            <?php $row(t('inquiries.show.address'), $address !== '' ? $address : null); ?>
        </dl>

        <h3 class="mt-3 text-xs font-semibold uppercase tracking-wide text-slate-400 dark:text-slate-500"><?= e(t('inquiries.show.customer')) ?></h3>
        <?php if ($customer !== null): ?>
            <p class="mt-1 text-sm"><a href="/kunden/<?= e($customer->id) ?>/bearbeiten" class="text-brand-700 hover:underline dark:text-brand-400"><?= e($customer->displayName()) ?></a></p>
        <?php else: ?>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400"><?= e(t('inquiries.show.no_customer')) ?></p>
            <?php foreach ($matches as $match): ?>
                <form method="post" action="/anfragen/<?= e($inquiry->id) ?>/kunde" class="mt-2">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="customer_id" value="<?= e($match->id) ?>">
                    <button type="submit" class="<?= $button ?>"><?= e(t('inquiries.show.assign_match', ['name' => $match->displayName()])) ?></button>
                </form>
            <?php endforeach; ?>
            <form method="post" action="/anfragen/<?= e($inquiry->id) ?>/kunde" class="mt-2 flex flex-wrap items-center gap-2">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <div class="min-w-[16rem] flex-1">
                    <?php renderLiveSearchField('customer_id', '/kunden/suche', null, null, t('inquiries.show.customer_search')); ?>
                </div>
                <button type="submit" class="<?= $button ?>"><?= e(t('inquiries.show.assign')) ?></button>
            </form>
            <form method="post" action="/anfragen/<?= e($inquiry->id) ?>/kunde" class="mt-2">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="create" value="1">
                <button type="submit" class="<?= $button ?>"><?= e(t('inquiries.show.create_customer')) ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>
