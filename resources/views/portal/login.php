<?php
/**
 * Sign-in page of the customer portal (Migration 206). The answer after a
 * request is always the same, whether the address is known or not.
 *
 * @var ?string $state null | sent | limited
 * @var string $email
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
        <?php if ($state === 'sent'): ?>
            <div class="notice ok" role="status">Falls die Adresse bei uns hinterlegt ist, haben Sie eine E-Mail mit einem Anmeldelink erhalten. Der Link ist 15 Minuten gültig.</div>
            <p class="muted small">Keine E-Mail bekommen? Bitte prüfen Sie auch den Spam-Ordner oder fordern Sie den Link in ein paar Minuten erneut an.</p>
        <?php else: ?>
            <?php if ($state === 'limited'): ?>
                <div class="notice err" role="alert">Es wurden zu viele Anmeldelinks angefordert. Bitte versuchen Sie es in 15 Minuten erneut.</div>
            <?php endif; ?>
            <p class="muted small">Hier finden Sie Ihre Angebote, Auftragsbestätigungen, Rechnungen und Veranstaltungen. Geben Sie Ihre bei uns hinterlegte E-Mail-Adresse ein, wir schicken Ihnen einen Anmeldelink.</p>
            <form method="post" action="/portal/anmelden">
                <input type="hidden" name="csrf_token" value="<?= e(Csrf::token()) ?>">
                <label class="field" for="email">E-Mail-Adresse</label>
                <input class="text" type="email" id="email" name="email" value="<?= e($email) ?>" required autocomplete="email" autofocus>
                <button type="submit" class="btn primary block">Anmeldelink anfordern</button>
            </form>
        <?php endif; ?>
    </div>
</main>
<?php require __DIR__ . '/../public/_portal_footer.php'; ?>
</body>
</html>
