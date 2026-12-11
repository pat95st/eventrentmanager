<?php
/**
 * Settings of the online offer acceptance (Migration 205).
 *
 * @var \App\Domain\Offer\OfferAcceptanceSettings $settings
 * @var array<string, string> $errors
 * @var array<string, mixed> $old
 */

use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\t;

$enabled = array_key_exists('csrf_token', $old)
    ? ($old['default_online_acceptance_enabled'] ?? '') === '1'
    : $settings->defaultOnlineAcceptanceEnabled;
$qrEnabled = array_key_exists('csrf_token', $old)
    ? ($old['pdf_qr_code_enabled'] ?? '') === '1'
    : $settings->pdfQrCodeEnabled;
$email = array_key_exists('notification_email', $old) ? (string) $old['notification_email'] : ($settings->notificationEmail ?? '');
$border = isset($errors['notificationEmail']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700';
?>
<div class="mb-6">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100"><?= e(t('settings.offer_acceptance.title')) ?></h1>
    <p class="text-sm text-slate-500 dark:text-slate-400"><?= e(t('settings.offer_acceptance.subtitle')) ?></p>
</div>

<form method="post" action="/einstellungen/online-annahme" class="space-y-5 rounded-lg border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
    <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">

    <label class="flex items-start gap-3">
        <input type="checkbox" name="default_online_acceptance_enabled" value="1" <?= $enabled ? 'checked' : '' ?>
               class="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
        <span>
            <span class="block text-sm font-medium text-slate-700 dark:text-slate-300"><?= e(t('settings.offer_acceptance.default_enabled')) ?></span>
            <span class="block text-xs text-slate-500 dark:text-slate-400"><?= e(t('settings.offer_acceptance.default_enabled_hint')) ?></span>
        </span>
    </label>

    <label class="flex items-start gap-3">
        <input type="checkbox" name="pdf_qr_code_enabled" value="1" <?= $qrEnabled ? 'checked' : '' ?>
               class="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
        <span>
            <span class="block text-sm font-medium text-slate-700 dark:text-slate-300"><?= e(t('settings.offer_acceptance.pdf_qr_code')) ?></span>
            <span class="block text-xs text-slate-500 dark:text-slate-400"><?= e(t('settings.offer_acceptance.pdf_qr_code_hint')) ?></span>
        </span>
    </label>

    <div>
        <label for="notification_email" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('settings.offer_acceptance.notification_email')) ?></label>
        <input type="email" id="notification_email" name="notification_email" value="<?= e($email) ?>" maxlength="255"
               class="mt-1 w-full max-w-md rounded-md border px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:bg-slate-900 <?= $border ?>">
        <?php if (isset($errors['notificationEmail'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['notificationEmail']) ?></p><?php endif; ?>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400"><?= e(t('settings.offer_acceptance.notification_email_hint')) ?></p>
    </div>

    <p class="text-xs text-slate-500 dark:text-slate-400"><?= e(t('settings.offer_acceptance.hint_links')) ?></p>

    <div>
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700"><?= e(t('common.save')) ?></button>
    </div>
</form>
