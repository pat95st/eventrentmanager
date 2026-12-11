<?php
/** Portal switched off, unknown page or no access (Migration 206). */

use App\Infrastructure\Http\CompanyBranding;

use function App\Infrastructure\Http\e;

$logo = CompanyBranding::darkLogoUrl() ?? CompanyBranding::logoUrl();
?>
<!DOCTYPE html>
<html lang="de">
<head>
<?php $pageTitle = 'Nicht verfügbar'; require __DIR__ . '/../public/_portal_head.php'; ?>
</head>
<body>
<main class="wrap">
    <div class="box card">
        <?php if ($logo !== null): ?><img src="<?= e($logo) ?>" alt=""><?php endif; ?>
        <h2>Seite nicht verfügbar</h2>
        <p class="muted small">Diese Seite gibt es nicht oder sie ist derzeit nicht verfügbar. Bitte wenden Sie sich an uns, wenn Sie Fragen haben.</p>
    </div>
</main>
<?php require __DIR__ . '/../public/_portal_footer.php'; ?>
</body>
</html>
