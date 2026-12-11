<?php
/**
 * Confirmation page of the sign-in link (Migration 206): signing in needs a
 * click, so mail link scanners do not use up the one-time link.
 *
 * @var string $token
 * @var bool $usable
 */

use App\Infrastructure\Http\CompanyBranding;
use App\Infrastructure\Http\Csrf;

use function App\Infrastructure\Http\e;

$logo = CompanyBranding::darkLogoUrl() ?? CompanyBranding::logoUrl();
?>
<!DOCTYPE html>
<html lang="de">
<head>
<?php $pageTitle = 'Kundenportal – Anmelden'; require __DIR__ . '/../public/_portal_head.php'; ?>
</head>
<body>
<main class="wrap">
    <div class="box card">
        <?php if ($logo !== null): ?><img src="<?= e($logo) ?>" alt=""><?php endif; ?>
        <h2>Kundenportal</h2>
        <?php if ($usable): ?>
            <p class="muted small">Sie bleiben auf diesem Gerät 30 Tage angemeldet.</p>
            <form method="post" action="/portal/anmelden/<?= e(rawurlencode($token)) ?>">
                <input type="hidden" name="csrf_token" value="<?= e(Csrf::token()) ?>">
                <button type="submit" class="btn primary block">Jetzt anmelden</button>
            </form>
        <?php else: ?>
            <div class="notice warn" role="alert">Dieser Anmeldelink ist abgelaufen oder wurde bereits verwendet.</div>
            <a class="btn block" href="/portal">Neuen Anmeldelink anfordern</a>
        <?php endif; ?>
    </div>
</main>
<?php require __DIR__ . '/../public/_portal_footer.php'; ?>
</body>
</html>
