<?php
/** Unknown token or offer not available (Migration 205), deliberately without any detail. */

use App\Infrastructure\Http\CompanyBranding;

use function App\Infrastructure\Http\e;

$logo = CompanyBranding::darkLogoUrl() ?? CompanyBranding::logoUrl();
?>
<!DOCTYPE html>
<html lang="de">
<head>
<?php $pageTitle = 'Angebot nicht verfügbar'; require __DIR__ . '/_portal_head.php'; ?>
</head>
<body>
<main class="wrap">
    <div class="box card">
        <?php if ($logo !== null): ?><img src="<?= e($logo) ?>" alt=""><?php endif; ?>
        <h2>Angebot nicht verfügbar</h2>
        <p class="muted small">Dieser Link ist ungültig oder das Angebot ist nicht mehr abrufbar. Bitte wenden Sie sich an uns, wenn Sie Fragen zu Ihrem Angebot haben.</p>
    </div>
</main>
<?php require __DIR__ . '/_portal_footer.php'; ?>
</body>
</html>
