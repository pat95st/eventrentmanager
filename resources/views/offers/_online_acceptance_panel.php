<?php
/**
 * Online acceptance panel on the offer page (Migration 205): public link,
 * switch per offer, customer responses as evidence.
 *
 * @var \App\Domain\Offer\Offer $offer
 * @var \App\Application\Offer\OnlineAcceptance\OfferOnlineAcceptanceStatus $onlineAcceptance
 */

use App\Domain\Offer\OfferCustomerResponseKind;
use App\Infrastructure\Http\Csrf;

use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\t;

$status = $onlineAcceptance;
$csrf = Csrf::token();
$button = 'rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800';
$kindClasses = [
    OfferCustomerResponseKind::Accepted->value => 'bg-green-100 text-green-700 dark:bg-green-950/40 dark:text-green-400',
    OfferCustomerResponseKind::Declined->value => 'bg-red-100 text-red-700 dark:bg-red-950/40 dark:text-red-400',
    OfferCustomerResponseKind::ChangeRequested->value => 'bg-amber-100 text-amber-700 dark:bg-amber-950/40 dark:text-amber-400',
];
?>
<div class="mb-6 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900" id="online-annahme">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300">
                <?= e(t('offers.online_acceptance.title')) ?>
                <span class="ml-1 rounded-full px-2 py-0.5 text-xs font-medium <?= $status->enabled ? 'bg-green-100 text-green-700 dark:bg-green-950/40 dark:text-green-400' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400' ?>">
                    <?= e(t($status->enabled ? 'offers.online_acceptance.enabled' : 'offers.online_acceptance.disabled')) ?>
                </span>
            </h2>
            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400"><?= e(t('offers.online_acceptance.hint')) ?></p>
        </div>
        <form method="post" action="/angebote/<?= e($offer->id) ?>/online-annahme/<?= $status->enabled ? 'deaktivieren' : 'aktivieren' ?>">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <button type="submit" class="<?= $button ?>"><?= e(t($status->enabled ? 'offers.online_acceptance.disable' : 'offers.online_acceptance.enable')) ?></button>
        </form>
    </div>

    <?php if ($status->enabled): ?>
        <div class="mt-3">
            <?php if ($status->url !== null): ?>
                <div class="flex flex-wrap items-center gap-2">
                    <input type="text" readonly value="<?= e($status->url) ?>" onclick="this.select()" data-online-acceptance-url
                           class="min-w-0 flex-1 rounded-md border border-slate-300 bg-slate-50 px-2 py-1.5 font-mono text-xs text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                    <button type="button" class="<?= $button ?>" data-copy-text="<?= e($status->url) ?>" data-copied-label="<?= e(t('offers.online_acceptance.copied')) ?>"
                            onclick="(function (b) {
                                var done = function () { b.textContent = b.dataset.copiedLabel; };
                                var fallback = function () {
                                    var input = b.parentNode.querySelector('[data-online-acceptance-url]');
                                    input.focus(); input.select();
                                    try { if (document.execCommand('copy')) { done(); } } catch (e) {}
                                };
                                if (navigator.clipboard && window.isSecureContext) {
                                    navigator.clipboard.writeText(b.dataset.copyText).then(done, fallback);
                                } else {
                                    fallback();
                                }
                            })(this)"><?= e(t('offers.online_acceptance.copy')) ?></button>
                    <a href="<?= e($status->url) ?>" target="_blank" rel="noopener" class="<?= $button ?>"><?= e(t('offers.online_acceptance.open')) ?></a>
                    <form method="post" action="/angebote/<?= e($offer->id) ?>/online-annahme/link/erneuern" data-confirm-key="offers.online_acceptance_regenerate" data-confirm="<?= e(t('offers.online_acceptance.confirm_regenerate')) ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <button type="submit" class="<?= $button ?>"><?= e(t('offers.online_acceptance.regenerate')) ?></button>
                    </form>
                </div>
                <?php if ($status->isDraft): ?>
                    <p class="mt-2 text-xs text-amber-700 dark:text-amber-400"><?= e(t('offers.online_acceptance.draft_hint')) ?></p>
                <?php elseif ($status->blockedReason !== null): ?>
                    <p class="mt-2 text-xs text-slate-500 dark:text-slate-400"><?= e(t('offers.online_acceptance.customer_sees', ['reason' => $status->blockedReason])) ?></p>
                <?php endif; ?>
            <?php elseif (!$status->baseUrlConfigured): ?>
                <p class="text-xs text-amber-700 dark:text-amber-400"><?= e(t('offers.online_acceptance.no_base_url')) ?></p>
            <?php else: ?>
                <p class="text-xs text-slate-500 dark:text-slate-400"><?= e(t('offers.online_acceptance.link_not_yet')) ?></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($status->responses !== []): ?>
        <h3 class="mt-4 text-xs font-semibold uppercase tracking-wide text-slate-400 dark:text-slate-500"><?= e(t('offers.online_acceptance.responses_title')) ?></h3>
        <ul class="mt-2 divide-y divide-slate-100 text-sm dark:divide-slate-800">
            <?php foreach ($status->responses as $response): ?>
                <?php $version = $response->termsVersionId !== null ? ($status->termsVersions[$response->termsVersionId] ?? null) : null; ?>
                <li class="py-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full px-2 py-0.5 text-xs font-medium <?= $kindClasses[$response->kind->value] ?>"><?= e($response->kind->label()) ?></span>
                        <span class="text-xs text-slate-500 dark:text-slate-400"><?= e($response->createdAt->format('d.m.Y H:i')) ?> Uhr</span>
                        <?php if ($response->signerName !== null): ?>
                            <span class="text-slate-700 dark:text-slate-300"><?= e(t('offers.online_acceptance.signed_by', ['name' => $response->signerName])) ?></span>
                        <?php endif; ?>
                        <?php if ($version !== null): ?>
                            <span class="text-xs text-slate-500 dark:text-slate-400"><?= e(t('offers.online_acceptance.terms_version', ['number' => $version->versionNumber])) ?></span>
                        <?php endif; ?>
                        <?php if ($response->orderConfirmationId !== null): ?>
                            <a href="/auftragsbestaetigungen/<?= e($response->orderConfirmationId) ?>" class="text-xs text-brand-700 hover:underline dark:text-brand-400"><?= e(t('offers.online_acceptance.order_confirmation')) ?></a>
                        <?php endif; ?>
                        <?php if ($response->rentalId !== null): ?>
                            <a href="/veranstaltungen/<?= e($response->rentalId) ?>" class="text-xs text-brand-700 hover:underline dark:text-brand-400"><?= e(t('offers.online_acceptance.rental')) ?></a>
                        <?php endif; ?>
                    </div>
                    <?php if ($response->message !== null): ?>
                        <p class="mt-1 whitespace-pre-line text-slate-700 dark:text-slate-300"><?= e($response->message) ?></p>
                    <?php endif; ?>
                    <?php $snapshot = $response->snapshotData(); ?>
                    <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">
                        <?= $response->ipAddress !== null ? e(t('offers.online_acceptance.ip', ['ip' => $response->ipAddress])) : '' ?>
                        <?php if ($snapshot !== null): ?>
                            · <?= e(t('offers.online_acceptance.snapshot_total', ['total' => number_format((float) ($snapshot['totals']['grossTotal'] ?? 0), 2, ',', '.')])) ?>
                        <?php endif; ?>
                    </p>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>
