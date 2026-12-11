<?php
/** Imprint and privacy links of the customer-facing pages, same logic as layout.php. */

use App\Infrastructure\Http\LegalFooterLinks;

use function App\Infrastructure\Http\e;

$legalSettings = LegalFooterLinks::get();
$imprintHref = $legalSettings !== null && $legalSettings->imprintMode === 'link' && ($legalSettings->imprintUrl ?? '') !== ''
    ? $legalSettings->imprintUrl
    : '/impressum';
$privacyHref = $legalSettings !== null && $legalSettings->privacyMode === 'link' && ($legalSettings->privacyUrl ?? '') !== ''
    ? $legalSettings->privacyUrl
    : '/datenschutz';
?>
<footer class="legal">
    <a href="<?= e($imprintHref) ?>" target="_blank" rel="noopener">Impressum</a>
    <a href="<?= e($privacyHref) ?>" target="_blank" rel="noopener">Datenschutz</a>
</footer>
