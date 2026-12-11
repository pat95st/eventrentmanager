<?php
/**
 * Customer portal: inquiries of the customer with their status (Migration 206).
 *
 * @var \App\Domain\Customer\Customer $customer
 * @var \App\Domain\Inquiry\Inquiry[] $inquiries
 * @var bool $sent
 */

use App\Domain\Inquiry\InquiryStatus;

use function App\Infrastructure\Http\e;

$classes = [InquiryStatus::New->value => 'info', InquiryStatus::InProgress->value => 'warn', InquiryStatus::OfferCreated->value => 'ok', InquiryStatus::Declined->value => 'err'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
<?php $pageTitle = 'Anfragen'; require __DIR__ . '/../public/_portal_head.php'; ?>
</head>
<body>
<?php $active = 'inquiries'; require __DIR__ . '/_top.php'; ?>
<main class="wrap">
    <?php if ($sent): ?>
        <div class="notice ok" role="status">Vielen Dank! Ihre Anfrage ist bei uns eingegangen. Wir melden uns mit einem Angebot.</div>
    <?php endif; ?>
    <section class="card">
        <h2>Ihre Anfragen</h2>
        <?php if ($inquiries === []): ?>
            <p class="muted small">Sie haben noch keine Anfragen gestellt.</p>
        <?php else: ?>
            <ul class="list">
                <?php foreach ($inquiries as $inquiry): ?>
                    <li>
                        <div>
                            <span class="title"><?= e($inquiry->eventType ?? 'Anfrage') ?></span>
                            <span class="badge <?= e($classes[$inquiry->status->value]) ?>"><?= e($inquiry->status->label()) ?></span>
                            <span class="meta">
                                <?php if ($inquiry->startDate !== null && $inquiry->endDate !== null): ?><?= e($inquiry->startDate->format('d.m.Y')) ?> – <?= e($inquiry->endDate->format('d.m.Y')) ?> · <?php endif; ?>
                                gesendet am <?= e($inquiry->createdAt->format('d.m.Y')) ?>
                            </span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <div class="actions"><a class="btn primary" href="/portal/anfragen/neu">Neue Anfrage stellen</a></div>
    </section>
</main>
<?php require __DIR__ . '/../public/_portal_footer.php'; ?>
</body>
</html>
