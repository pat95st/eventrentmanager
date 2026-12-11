<?php
/**
 * Portal access of a customer (Migration 206): block or allow sign-in.
 *
 * @var \App\Domain\Customer\Customer $customer
 */

use App\Infrastructure\Http\Csrf;
use App\Infrastructure\Http\CustomerPortalPanels;

use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\t;

if (!CustomerPortalPanels::available()) {
    return;
}
$blocked = CustomerPortalPanels::customerBlocked($customer->id);
?>
<div class="mb-4 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900" id="kundenportal">
    <form method="post" action="/kunden/<?= e($customer->id) ?>/kundenportal" class="flex flex-wrap items-center justify-between gap-3">
        <input type="hidden" name="csrf_token" value="<?= e(Csrf::token()) ?>">
        <input type="hidden" name="blocked" value="<?= $blocked ? '0' : '1' ?>">
        <div>
            <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300">
                <?= e(t('customers.customer_portal.title')) ?>
                <span class="ml-1 rounded-full px-2 py-0.5 text-xs font-medium <?= $blocked ? 'bg-red-100 text-red-700 dark:bg-red-950/40 dark:text-red-400' : 'bg-green-100 text-green-700 dark:bg-green-950/40 dark:text-green-400' ?>">
                    <?= e(t($blocked ? 'customers.customer_portal.blocked' : 'customers.customer_portal.allowed')) ?>
                </span>
            </h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">
                <?= e(t(CustomerPortalPanels::portalEnabled() ? 'customers.customer_portal.hint' : 'customers.customer_portal.portal_off')) ?>
            </p>
        </div>
        <button type="submit" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
            <?= e(t($blocked ? 'customers.customer_portal.allow' : 'customers.customer_portal.block')) ?>
        </button>
    </form>
</div>
