<?php
/**
 * Catalog flag "im Kundenportal anzeigen" on the article page (Migration 206).
 *
 * @var \App\Domain\Article\Article $article
 */

use App\Infrastructure\Http\Csrf;
use App\Infrastructure\Http\CustomerPortalPanels;

use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\t;

if (!CustomerPortalPanels::available()) {
    return;
}
$listed = CustomerPortalPanels::articleListed($article->id);
$visible = $article->isActive && $article->isRentableIndividually && $article->isBillable;
?>
<div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900" id="kundenportal">
    <form method="post" action="/artikel/<?= e($article->id) ?>/kundenportal" class="flex flex-wrap items-center justify-between gap-3">
        <input type="hidden" name="csrf_token" value="<?= e(Csrf::token()) ?>">
        <input type="hidden" name="listed" value="<?= $listed ? '0' : '1' ?>">
        <div>
            <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300"><?= e(t('articles.customer_portal.title')) ?></h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">
                <?= e(t($listed ? 'articles.customer_portal.listed' : 'articles.customer_portal.not_listed')) ?>
                <?php if ($listed && !$visible): ?><span class="text-amber-700 dark:text-amber-400"><?= e(t('articles.customer_portal.hidden_hint')) ?></span><?php endif; ?>
            </p>
        </div>
        <button type="submit" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
            <?= e(t($listed ? 'articles.customer_portal.remove' : 'articles.customer_portal.add')) ?>
        </button>
    </form>
</div>
