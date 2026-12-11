<?php
/**
 * Header and navigation of the customer portal pages (Migration 206).
 *
 * @var string $pageTitle
 * @var ?\App\Domain\Customer\Customer $customer
 * @var ?string $active documents | rentals | inquiries | new-inquiry
 */

use App\Infrastructure\Http\CompanyBranding;
use App\Infrastructure\Http\Csrf;

use function App\Infrastructure\Http\e;

$logo = CompanyBranding::darkLogoUrl() ?? CompanyBranding::logoUrl();
$companyName = (string) (CompanyBranding::get()?->name ?? '');
$active ??= null;
$customer ??= null;
?>
<header class="top">
    <div class="wrap top-inner">
        <?php if ($logo !== null): ?><img src="<?= e($logo) ?>" alt=""><?php endif; ?>
        <div class="top-title">
            <h1><?= e($pageTitle) ?></h1>
            <p><?= e($customer !== null ? $customer->displayName() : ($companyName !== '' ? $companyName : 'Kundenportal')) ?></p>
        </div>
        <?php if ($customer !== null): ?>
            <form method="post" action="/portal/abmelden">
                <input type="hidden" name="csrf_token" value="<?= e(Csrf::token()) ?>">
                <button type="submit" class="btn small">Abmelden</button>
            </form>
        <?php endif; ?>
    </div>
    <?php if ($customer !== null): ?>
        <nav class="tabs wrap" aria-label="Kundenportal">
            <a href="/portal" class="<?= $active === 'documents' ? 'active' : '' ?>">Dokumente</a>
            <a href="/portal/veranstaltungen" class="<?= $active === 'rentals' ? 'active' : '' ?>">Veranstaltungen</a>
            <a href="/portal/anfragen" class="<?= $active === 'inquiries' ? 'active' : '' ?>">Anfragen</a>
            <a href="/portal/anfragen/neu" class="<?= $active === 'new-inquiry' ? 'active' : '' ?>">Neue Anfrage</a>
        </nav>
    <?php endif; ?>
</header>
