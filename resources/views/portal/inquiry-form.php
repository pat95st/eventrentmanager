<?php
/**
 * Inquiry form (Migration 206): in the customer portal (prefilled with the
 * customer) and as public form for new customers (/anfrage) with privacy
 * checkbox and honeypot. Optional article selection from the portal
 * catalog with non-binding daily prices; availability is not shown.
 *
 * @var ?\App\Domain\CustomerPortal\CustomerPortalSession $session
 * @var ?\App\Domain\Customer\Customer $customer
 * @var list<array{id: string, name: string, shortText: ?string, category: ?string, dailyPrice: ?string, imagePath: ?string}> $catalog
 * @var array<string, string> $errors
 * @var array<string, mixed> $old
 * @var string $action
 * @var bool $sent
 */

use App\Infrastructure\Http\Csrf;
use App\Infrastructure\Http\LegalFooterLinks;

use function App\Infrastructure\Http\e;

$isPublic = $customer === null;
$value = static fn (string $key): string => is_scalar($old[$key] ?? null) ? (string) $old[$key] : '';
$quantities = is_array($old['items'] ?? null) ? $old['items'] : [];
$error = static fn (string $key): string => isset($errors[$key]) ? '<p class="field-error">' . e($errors[$key]) . '</p>' : '';
$legal = LegalFooterLinks::get();
$privacyHref = $legal !== null && $legal->privacyMode === 'link' && ($legal->privacyUrl ?? '') !== '' ? $legal->privacyUrl : '/datenschutz';
$money = static fn (string $amount): string => number_format((float) $amount, 2, ',', '.') . ' €';
$groups = [];
foreach ($catalog as $entry) {
    $groups[$entry['category'] ?? 'Weitere Artikel'][] = $entry;
}
$input = static function (string $name, string $label, string $type, bool $required, string $value, string $error, string $autocomplete = ''): string {
    return '<div><label class="field" for="' . $name . '">' . e($label) . ($required ? ' *' : '') . '</label>'
        . '<input class="text" type="' . $type . '" id="' . $name . '" name="' . $name . '" value="' . e($value) . '"'
        . ($required ? ' required' : '') . ($autocomplete !== '' ? ' autocomplete="' . $autocomplete . '"' : '') . '>' . $error . '</div>';
};
?>
<!DOCTYPE html>
<html lang="de">
<head>
<?php $pageTitle = 'Anfrage'; require __DIR__ . '/../public/_portal_head.php'; ?>
</head>
<body>
<?php $active = 'new-inquiry'; require __DIR__ . '/_top.php'; ?>
<main class="wrap">
    <?php if ($sent): ?>
        <div class="notice ok" role="status">Vielen Dank! Ihre Anfrage ist bei uns eingegangen. Wir melden uns so schnell wie möglich mit einem Angebot.</div>
    <?php else: ?>
    <?php if (isset($errors['general'])): ?>
        <div class="notice err" role="alert"><?= e($errors['general']) ?></div>
    <?php elseif ($errors !== []): ?>
        <div class="notice err" role="alert">Bitte prüfen Sie die markierten Angaben.</div>
    <?php endif; ?>

    <form method="post" action="<?= e($action) ?>">
        <input type="hidden" name="csrf_token" value="<?= e(Csrf::token()) ?>">
        <?php if ($isPublic): ?>
            <div class="hp" aria-hidden="true">
                <label for="website">Website</label>
                <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
            </div>
        <?php endif; ?>

        <section class="card">
            <h2>Ihre Veranstaltung</h2>
            <div class="grid-2">
                <?= $input('start_date', 'Von', 'date', true, $value('start_date'), $error('start_date')) ?>
                <?= $input('end_date', 'Bis', 'date', true, $value('end_date'), $error('end_date')) ?>
                <?= $input('event_type', 'Art der Veranstaltung', 'text', false, $value('event_type'), $error('event_type')) ?>
                <?= $input('event_location', 'Ort', 'text', false, $value('event_location'), $error('event_location')) ?>
            </div>
            <label class="field" for="message">Ihre Nachricht</label>
            <textarea class="text" id="message" name="message" rows="5" maxlength="5000" placeholder="Was dürfen wir für Sie tun? Personenzahl, Ablauf, besondere Wünsche …"><?= e($value('message')) ?></textarea>
            <?= $error('message') ?>
        </section>

        <?php if ($catalog !== []): ?>
            <section class="card">
                <h2>Gewünschte Artikel <span class="muted small">(optional)</span></h2>
                <p class="muted small">Preise pro Tag, unverbindlich, zzgl. ggf. anfallender Steuern, Transport und Personal. Die Verfügbarkeit prüfen wir für Ihr Angebot.</p>
                <?= $error('items') ?>
                <?php foreach ($groups as $category => $entries): ?>
                    <div class="catalog-group"><?= e($category) ?></div>
                    <div class="catalog">
                        <?php foreach ($entries as $entry): ?>
                            <div class="item">
                                <?php if ($entry['imagePath'] !== null): ?>
                                    <img src="/portal/katalog/bild/<?= e(rawurlencode($entry['id'])) ?>" alt="" loading="lazy">
                                <?php endif; ?>
                                <div class="body">
                                    <span class="title"><?= e($entry['name']) ?></span>
                                    <?php if ($entry['shortText'] !== null): ?><span class="muted small"><?= e($entry['shortText']) ?></span><?php endif; ?>
                                    <?php if ($entry['dailyPrice'] !== null): ?><span class="small"><?= e($money($entry['dailyPrice'])) ?> / Tag</span><?php endif; ?>
                                    <label class="qty small">Menge
                                        <input class="text" type="number" min="0" max="999" inputmode="numeric" name="items[<?= e($entry['id']) ?>]" value="<?= e(is_scalar($quantities[$entry['id']] ?? null) ? (string) $quantities[$entry['id']] : '') ?>">
                                    </label>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <section class="card">
            <h2>Kontakt</h2>
            <div class="grid-2">
                <?= $input('company_name', 'Firma', 'text', false, $value('company_name'), $error('company_name'), 'organization') ?>
                <div></div>
                <?= $input('first_name', 'Vorname', 'text', true, $value('first_name'), $error('first_name'), 'given-name') ?>
                <?= $input('last_name', 'Nachname', 'text', true, $value('last_name'), $error('last_name'), 'family-name') ?>
                <?= $input('email', 'E-Mail', 'email', true, $value('email'), $error('email'), 'email') ?>
                <?= $input('phone', 'Telefon', 'tel', $isPublic, $value('phone'), $error('phone'), 'tel') ?>
            </div>
            <?php if ($isPublic): ?>
                <details class="more">
                    <summary>Adresse angeben (optional)</summary>
                    <div class="inner grid-2">
                        <?= $input('street', 'Straße und Hausnummer', 'text', false, $value('street'), $error('street'), 'street-address') ?>
                        <?= $input('postal_code', 'PLZ', 'text', false, $value('postal_code'), $error('postal_code'), 'postal-code') ?>
                        <?= $input('city', 'Ort', 'text', false, $value('city'), $error('city'), 'address-level2') ?>
                    </div>
                </details>
                <label class="check">
                    <input type="checkbox" name="privacy" value="1" <?= $value('privacy') === '1' ? 'checked' : '' ?> required>
                    <span>Ich habe die <a href="<?= e($privacyHref) ?>" target="_blank" rel="noopener">Datenschutzerklärung</a> gelesen und bin einverstanden, dass meine Angaben zur Bearbeitung der Anfrage gespeichert werden. *</span>
                </label>
                <?= $error('privacy') ?>
            <?php endif; ?>
            <button type="submit" class="btn primary block">Anfrage senden</button>
            <p class="muted small">Die Anfrage ist unverbindlich. Sie erhalten von uns ein Angebot.</p>
        </section>
    </form>
    <?php endif; ?>
    <?php if ($isPublic): ?>
        <p class="muted small">Schon Kunde? <a href="/portal">Zum Kundenportal</a></p>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../public/_portal_footer.php'; ?>
</body>
</html>
