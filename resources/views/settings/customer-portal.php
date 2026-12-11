<?php
/**
 * Settings of the customer portal (Migration 206).
 *
 * @var \App\Domain\CustomerPortal\CustomerPortalSettings $settings
 * @var list<array{id: string, name: string, visible: bool}> $catalog
 * @var ?string $portalUrl
 * @var ?string $inquiryUrl
 */

use App\Infrastructure\Http\Csrf;

use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\t;

$csrf = Csrf::token();
$checkbox = 'mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500';
?>
<div class="mb-6">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100"><?= e(t('settings.customer_portal.title')) ?></h1>
    <p class="text-sm text-slate-500 dark:text-slate-400"><?= e(t('settings.customer_portal.subtitle')) ?></p>
</div>

<form method="post" action="/einstellungen/kundenportal" class="space-y-5 rounded-lg border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

    <label class="flex items-start gap-3">
        <input type="checkbox" name="enabled" value="1" <?= $settings->enabled ? 'checked' : '' ?> class="<?= $checkbox ?>">
        <span>
            <span class="block text-sm font-medium text-slate-700 dark:text-slate-300"><?= e(t('settings.customer_portal.enabled')) ?></span>
            <span class="block text-xs text-slate-500 dark:text-slate-400"><?= e(t('settings.customer_portal.enabled_hint')) ?></span>
            <?php if ($portalUrl !== null): ?>
                <a href="<?= e($portalUrl) ?>" target="_blank" rel="noopener" class="text-xs text-brand-700 hover:underline dark:text-brand-400"><?= e($portalUrl) ?></a>
            <?php endif; ?>
        </span>
    </label>

    <label class="flex items-start gap-3">
        <input type="checkbox" name="public_inquiry_enabled" value="1" <?= $settings->publicInquiryEnabled ? 'checked' : '' ?> class="<?= $checkbox ?>">
        <span>
            <span class="block text-sm font-medium text-slate-700 dark:text-slate-300"><?= e(t('settings.customer_portal.public_inquiry')) ?></span>
            <span class="block text-xs text-slate-500 dark:text-slate-400"><?= e(t('settings.customer_portal.public_inquiry_hint')) ?></span>
            <?php if ($inquiryUrl !== null): ?>
                <a href="<?= e($inquiryUrl) ?>" target="_blank" rel="noopener" class="text-xs text-brand-700 hover:underline dark:text-brand-400"><?= e($inquiryUrl) ?></a>
            <?php endif; ?>
        </span>
    </label>

    <?php if ($portalUrl === null): ?>
        <p class="text-xs text-amber-700 dark:text-amber-400"><?= e(t('settings.customer_portal.no_base_url')) ?></p>
    <?php endif; ?>
    <p class="text-xs text-slate-500 dark:text-slate-400"><?= e(t('settings.customer_portal.hint_mails')) ?></p>

    <div>
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700"><?= e(t('common.save')) ?></button>
    </div>
</form>

<div class="mt-6 rounded-lg border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
    <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300"><?= e(t('settings.customer_portal.catalog_title')) ?></h2>
    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400"><?= e(t('settings.customer_portal.catalog_hint')) ?></p>
    <?php if ($catalog === []): ?>
        <p class="mt-3 text-sm text-slate-500 dark:text-slate-400"><?= e(t('settings.customer_portal.catalog_empty')) ?></p>
    <?php else: ?>
        <ul class="mt-3 divide-y divide-slate-100 text-sm dark:divide-slate-800">
            <?php foreach ($catalog as $entry): ?>
                <li class="flex items-center justify-between gap-3 py-2">
                    <span>
                        <a href="/artikel/<?= e($entry['id']) ?>" class="text-brand-700 hover:underline dark:text-brand-400"><?= e($entry['name']) ?></a>
                        <?php if (!$entry['visible']): ?><span class="ml-1 text-xs text-amber-700 dark:text-amber-400"><?= e(t('articles.customer_portal.hidden_hint')) ?></span><?php endif; ?>
                    </span>
                    <form method="post" action="/einstellungen/kundenportal/katalog/<?= e($entry['id']) ?>/entfernen">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <button type="submit" class="text-xs text-red-600 hover:underline dark:text-red-400"><?= e(t('articles.customer_portal.remove')) ?></button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>
