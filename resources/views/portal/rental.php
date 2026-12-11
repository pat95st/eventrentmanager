<?php
/**
 * Customer portal: one event with rented articles and documents
 * (Migration 206). Prices are only in the documents.
 *
 * @var \App\Domain\Customer\Customer $customer
 * @var array{id: string, eventName: string, location: ?string, startDate: string, endDate: string, checklistToken: ?string} $rental
 * @var list<array{name: string, quantity: int}> $items
 * @var list<array<string, mixed>> $offers
 * @var list<array<string, mixed>> $orderConfirmations
 * @var list<array<string, mixed>> $invoices
 * @var list<array<string, mixed>> $deposits
 */

use function App\Infrastructure\Http\e;

$l = require __DIR__ . '/_labels.php';
$doc = static fn (string $type, string $id): string => '/portal/dokument/' . $type . '/' . rawurlencode($id);
$today = (new DateTimeImmutable('today'))->format('Y-m-d');
$running = $rental['startDate'] <= $today && $rental['endDate'] >= $today;
$documents = [];
foreach ($offers as $row) {
    $documents[] = ['Angebot ' . $row['number'], $doc('offer', $row['id'])];
}
foreach ($orderConfirmations as $row) {
    $documents[] = ['Auftragsbestätigung ' . $row['number'], $doc('order_confirmation', $row['id'])];
}
foreach ($invoices as $row) {
    $documents[] = ['Rechnung ' . $row['number'], $doc('invoice', $row['id'])];
}
foreach ($deposits as $row) {
    $documents[] = ['Kautionsbeleg vom ' . $l['date']($row['bookedOn']), $doc('deposit', $row['id'])];
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<?php $pageTitle = $rental['eventName']; require __DIR__ . '/../public/_portal_head.php'; ?>
</head>
<body>
<?php $active = 'rentals'; require __DIR__ . '/_top.php'; ?>
<main class="wrap">
    <p class="small"><a href="/portal/veranstaltungen">← Alle Veranstaltungen</a></p>
    <section class="card">
        <dl class="facts">
            <div><dt>Veranstaltung</dt><dd><?= e($rental['eventName']) ?></dd></div>
            <div><dt>Zeitraum</dt><dd><?= e($l['period']($rental['startDate'], $rental['endDate'])) ?></dd></div>
            <?php if ($rental['location'] !== null): ?><div><dt>Ort</dt><dd><?= e($rental['location']) ?></dd></div><?php endif; ?>
        </dl>
        <?php if ($running && $rental['checklistToken'] !== null): ?>
            <div class="actions"><a class="btn primary" href="/kundencheckliste/<?= e(rawurlencode($rental['checklistToken'])) ?>">Checkliste vor dem Abbau öffnen</a></div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Gemietete Artikel</h2>
        <?php if ($items === []): ?>
            <p class="muted small">Für diese Veranstaltung sind keine Artikel hinterlegt.</p>
        <?php else: ?>
            <table class="lines">
                <thead><tr><th>Artikel</th><th class="num">Menge</th></tr></thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <tr><td><?= e($item['name']) ?></td><td class="num"><?= (int) $item['quantity'] ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Dokumente</h2>
        <?php if ($documents === []): ?>
            <p class="muted small">Zu dieser Veranstaltung liegen noch keine Dokumente vor.</p>
        <?php else: ?>
            <ul class="list">
                <?php foreach ($documents as [$title, $href]): ?>
                    <li><span class="title"><?= e($title) ?></span><a class="btn small" href="<?= e($href) ?>" target="_blank" rel="noopener">PDF</a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</main>
<?php require __DIR__ . '/../public/_portal_footer.php'; ?>
</body>
</html>
