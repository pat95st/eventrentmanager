<?php
/**
 * Customer portal: rental history (Migration 206).
 *
 * @var \App\Domain\Customer\Customer $customer
 * @var list<array{id: string, eventName: string, location: ?string, startDate: string, endDate: string}> $rentals
 */

use function App\Infrastructure\Http\e;

$l = require __DIR__ . '/_labels.php';
$today = (new DateTimeImmutable('today'))->format('Y-m-d');
$state = static fn (array $r): array => match (true) {
    $r['startDate'] > $today => ['Geplant', 'info'],
    $r['endDate'] < $today => ['Abgeschlossen', ''],
    default => ['Läuft', 'ok'],
};
$upcoming = array_values(array_filter($rentals, static fn (array $r): bool => $r['endDate'] >= $today));
$past = array_values(array_filter($rentals, static fn (array $r): bool => $r['endDate'] < $today));
$sections = [['Aktuelle und kommende Veranstaltungen', array_reverse($upcoming)], ['Vergangene Veranstaltungen', $past]];
?>
<!DOCTYPE html>
<html lang="de">
<head>
<?php $pageTitle = 'Veranstaltungen'; require __DIR__ . '/../public/_portal_head.php'; ?>
</head>
<body>
<?php $active = 'rentals'; require __DIR__ . '/_top.php'; ?>
<main class="wrap">
    <?php foreach ($sections as [$title, $rows]): ?>
        <section class="card">
            <h2><?= e($title) ?></h2>
            <?php if ($rows === []): ?>
                <p class="muted small">Keine Veranstaltungen.</p>
            <?php else: ?>
                <ul class="list">
                    <?php foreach ($rows as $rental): ?>
                        <?php [$label, $class] = $state($rental); ?>
                        <li>
                            <div>
                                <span class="title"><?= e($rental['eventName']) ?></span> <span class="badge <?= e($class) ?>"><?= e($label) ?></span>
                                <span class="meta"><?= e($l['period']($rental['startDate'], $rental['endDate'])) ?><?= $rental['location'] !== null ? ' · ' . e($rental['location']) : '' ?></span>
                            </div>
                            <div class="links"><a class="btn small" href="/portal/veranstaltungen/<?= e(rawurlencode($rental['id'])) ?>">Details</a></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</main>
<?php require __DIR__ . '/../public/_portal_footer.php'; ?>
</body>
</html>
