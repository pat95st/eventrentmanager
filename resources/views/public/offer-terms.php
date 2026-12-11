<?php
/**
 * Full text of the rental terms version of an offer page (Migration 205).
 *
 * @var \App\Application\Offer\OnlineAcceptance\OfferAcceptancePage $page
 */

use App\Infrastructure\Http\CompanyBranding;

use function App\Infrastructure\Http\e;

$version = $page->termsVersion;
$logo = CompanyBranding::darkLogoUrl() ?? CompanyBranding::logoUrl();
?>
<!DOCTYPE html>
<html lang="de">
<head>
<?php $pageTitle = 'Vermietbedingungen'; require __DIR__ . '/_portal_head.php'; ?>
</head>
<body>
<header class="top">
    <div class="wrap top-inner">
        <?php if ($logo !== null): ?><img src="<?= e($logo) ?>" alt=""><?php endif; ?>
        <div class="top-title">
            <h1>Vermietbedingungen</h1>
            <p>Version <?= (int) $version->versionNumber ?> vom <?= e($version->createdAt->format('d.m.Y')) ?></p>
        </div>
    </div>
</header>
<main class="wrap">
    <section class="card">
        <div class="terms-text"><?= e($version->termsMarkdown) ?></div>
        <div class="actions">
            <a class="btn" href="/angebot/<?= e(rawurlencode($page->token)) ?>">Zurück zum Angebot <?= e($page->detail->offer->offerNumber) ?></a>
        </div>
    </section>
</main>
<?php require __DIR__ . '/_portal_footer.php'; ?>
</body>
</html>
