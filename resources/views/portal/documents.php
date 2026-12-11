<?php
/**
 * Customer portal: documents (Migration 206). Offers link to the online
 * acceptance page if it is available for them.
 *
 * @var \App\Domain\CustomerPortal\CustomerPortalSession $session
 * @var \App\Domain\Customer\Customer $customer
 * @var list<array<string, mixed>> $offers
 * @var array<string, string> $acceptanceLinks offer id => path
 * @var list<array<string, mixed>> $orderConfirmations
 * @var list<array<string, mixed>> $invoices
 * @var list<array<string, mixed>> $corrections
 * @var list<array<string, mixed>> $deposits
 */

use function App\Infrastructure\Http\e;

$l = require __DIR__ . '/_labels.php';
$doc = static fn (string $type, string $id): string => '/portal/dokument/' . $type . '/' . rawurlencode($id);
$depositTypes = ['collected' => 'Kaution erhalten', 'authorized' => 'Kaution vorgemerkt', 'refunded' => 'Kaution erstattet', 'offset' => 'Kaution verrechnet', 'released' => 'Vormerkung freigegeben', 'reversal' => 'Storno'];
$openInvoices = array_values(array_filter($invoices, static fn (array $i): bool => $i['status'] === 'sent'));
?>
<!DOCTYPE html>
<html lang="de">
<head>
<?php $pageTitle = 'Kundenportal'; require __DIR__ . '/../public/_portal_head.php'; ?>
</head>
<body>
<?php $active = 'documents'; require __DIR__ . '/_top.php'; ?>
<main class="wrap">
    <?php if ($openInvoices !== []): ?>
        <div class="notice warn" role="status"><?= count($openInvoices) === 1 ? 'Eine Rechnung ist noch offen.' : count($openInvoices) . ' Rechnungen sind noch offen.' ?></div>
    <?php endif; ?>

    <section class="card">
        <h2>Angebote</h2>
        <?php if ($offers === []): ?>
            <p class="muted small">Es liegen keine Angebote vor.</p>
        <?php else: ?>
            <ul class="list">
                <?php foreach ($offers as $offer): ?>
                    <?php [$label, $class] = $l['offer']($offer['status']); ?>
                    <li>
                        <div>
                            <span class="title">Angebot <?= e($offer['number']) ?></span> <span class="badge <?= e($class) ?>"><?= e($label) ?></span>
                            <span class="meta"><?= e($l['period']($offer['startDate'], $offer['endDate'])) ?><?= $offer['location'] !== null ? ' · ' . e($offer['location']) : '' ?><?= $offer['status'] === 'sent' && $offer['validUntil'] !== null ? ' · gültig bis ' . e($l['date']($offer['validUntil'])) : '' ?></span>
                        </div>
                        <div class="links">
                            <?php if (isset($acceptanceLinks[$offer['id']])): ?>
                                <a class="btn small <?= $offer['status'] === 'sent' ? 'primary' : '' ?>" href="<?= e($acceptanceLinks[$offer['id']]) ?>"><?= $offer['status'] === 'sent' ? 'Ansehen &amp; annehmen' : 'Ansehen' ?></a>
                            <?php endif; ?>
                            <a class="btn small" href="<?= e($doc('offer', $offer['id'])) ?>" target="_blank" rel="noopener">PDF</a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Auftragsbestätigungen</h2>
        <?php if ($orderConfirmations === []): ?>
            <p class="muted small">Es liegen keine Auftragsbestätigungen vor.</p>
        <?php else: ?>
            <ul class="list">
                <?php foreach ($orderConfirmations as $oc): ?>
                    <?php [$label, $class] = $l['orderConfirmation']($oc['status']); ?>
                    <li>
                        <div>
                            <span class="title">Auftragsbestätigung <?= e($oc['number']) ?></span> <span class="badge <?= e($class) ?>"><?= e($label) ?></span>
                            <span class="meta"><?= e($l['period']($oc['startDate'], $oc['endDate'])) ?><?= $oc['location'] !== null ? ' · ' . e($oc['location']) : '' ?></span>
                        </div>
                        <div class="links"><a class="btn small" href="<?= e($doc('order_confirmation', $oc['id'])) ?>" target="_blank" rel="noopener">PDF</a></div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Rechnungen</h2>
        <?php if ($invoices === [] && $corrections === []): ?>
            <p class="muted small">Es liegen keine Rechnungen vor.</p>
        <?php else: ?>
            <ul class="list">
                <?php foreach ($invoices as $invoice): ?>
                    <?php [$label, $class] = $l['invoice']($invoice['status']); ?>
                    <li>
                        <div>
                            <span class="title">Rechnung <?= e($invoice['number']) ?></span> <span class="badge <?= e($class) ?>"><?= e($label) ?></span>
                            <span class="meta">vom <?= e($l['date']($invoice['invoiceDate'])) ?><?= $invoice['status'] === 'sent' && $invoice['dueDate'] !== null ? ' · fällig am ' . e($l['date']($invoice['dueDate'])) : '' ?></span>
                        </div>
                        <div class="links">
                            <?php if ($invoice['status'] === 'sent' && $invoice['paymentToken'] !== null): ?>
                                <a class="btn small primary" href="/zahlung/<?= e(rawurlencode($invoice['paymentToken'])) ?>">Online bezahlen</a>
                            <?php endif; ?>
                            <a class="btn small" href="<?= e($doc('invoice', $invoice['id'])) ?>" target="_blank" rel="noopener">PDF</a>
                        </div>
                    </li>
                <?php endforeach; ?>
                <?php foreach ($corrections as $correction): ?>
                    <li>
                        <div>
                            <span class="title">Rechnungskorrektur <?= e($correction['number']) ?></span>
                            <span class="meta">zur Rechnung <?= e($correction['invoiceNumber']) ?> · vom <?= e($l['date']($correction['date'])) ?></span>
                        </div>
                        <div class="links"><a class="btn small" href="<?= e($doc('correction', $correction['id'])) ?>" target="_blank" rel="noopener">PDF</a></div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <?php if ($deposits !== []): ?>
        <section class="card">
            <h2>Kautionsbelege</h2>
            <ul class="list">
                <?php foreach ($deposits as $deposit): ?>
                    <li>
                        <div>
                            <span class="title"><?= e($depositTypes[$deposit['type']] ?? $deposit['type']) ?>: <?= e($l['money']($deposit['amount'])) ?></span>
                            <span class="meta"><?= e($deposit['eventName']) ?> · <?= e($l['date']($deposit['bookedOn'])) ?></span>
                        </div>
                        <div class="links"><a class="btn small" href="<?= e($doc('deposit', $deposit['id'])) ?>" target="_blank" rel="noopener">Beleg</a></div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <p class="muted small">Angemeldet als <?= e($session->email) ?>.</p>
</main>
<?php require __DIR__ . '/../public/_portal_footer.php'; ?>
</body>
</html>
