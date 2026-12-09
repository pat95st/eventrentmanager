<?php
/** @var string $token */
/** @var \App\Application\Deposit\DepositOverview $overview */
/** @var string|null $customerName */
/** @var string $companyName */
/** @var \App\Domain\OnlinePayment\OnlinePaymentProvider[] $providers */
/** @var string $currency */
/** @var string|null $notice */

use App\Domain\OnlinePayment\OnlinePaymentProvider;
use App\Infrastructure\Http\Csrf;
use App\Infrastructure\Http\Flash;

use function App\Infrastructure\Http\e;

$rental = $overview->rental;
$outstanding = $overview->outstandingCents();
$flashError = Flash::consumeError();
$noticeText = match ($notice) {
    'vorautorisiert' => ['green', 'Vielen Dank! Die Kaution wurde bei PayPal vorgemerkt. Der Betrag wird nur eingezogen, falls ein Schaden verrechnet werden muss, sonst wieder freigegeben.'],
    'bezahlt' => ['green', 'Vielen Dank! Ihre Kaution ist bei uns eingegangen. Sie wird nach der Rückgabe erstattet bzw. mit Schäden verrechnet.'],
    'in-bearbeitung' => ['amber', 'Ihre Zahlung wird noch vom Zahlungsanbieter bearbeitet.'],
    'abgebrochen' => ['slate', 'Die Zahlung wurde abgebrochen. Sie können es jederzeit erneut versuchen.'],
    'fehlgeschlagen' => ['red', 'Die Zahlung ist leider fehlgeschlagen. Bitte versuchen Sie es erneut oder wählen Sie eine andere Zahlungsart.'],
    default => null,
};
$noticeClasses = [
    'green' => 'border-green-200 bg-green-50 text-green-800',
    'amber' => 'border-amber-200 bg-amber-50 text-amber-800',
    'slate' => 'border-slate-200 bg-slate-50 text-slate-700',
    'red' => 'border-red-200 bg-red-50 text-red-800',
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Kaution hinterlegen</title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body class="min-h-screen bg-slate-50 antialiased">
    <div class="mx-auto max-w-xl px-4 py-10">
        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <div class="border-b border-slate-200 p-6">
                <?php if ($companyName !== ''): ?>
                    <p class="text-xs font-medium uppercase tracking-wide text-brand-600"><?= e($companyName) ?></p>
                <?php endif; ?>
                <h1 class="mt-1 text-xl font-semibold text-slate-900">Kaution · <?= e($rental->eventName) ?></h1>
                <p class="mt-1 text-sm text-slate-500">
                    <?= $customerName !== null ? e($customerName) . ' · ' : '' ?><?= e($rental->startDate->format('d.m.Y')) ?> – <?= e($rental->endDate->format('d.m.Y')) ?>
                </p>
            </div>

            <div class="space-y-4 p-6">
                <?php if ($noticeText !== null): ?>
                    <div class="rounded-md border p-3 text-sm <?= $noticeClasses[$noticeText[0]] ?>"><?= e($noticeText[1]) ?></div>
                <?php endif; ?>
                <?php if ($flashError !== null): ?>
                    <div class="rounded-md border p-3 text-sm <?= $noticeClasses['red'] ?>"><?= e($flashError) ?></div>
                <?php endif; ?>

                <?php if ($outstanding <= 0): ?>
                    <p class="text-center text-sm text-slate-600">Für diese Veranstaltung ist keine Kaution (mehr) offen.</p>
                <?php else: ?>
                    <div class="text-center">
                        <p class="text-sm text-slate-500">Zu hinterlegende Kaution</p>
                        <p class="mt-1 text-3xl font-semibold text-slate-900" style="font-variant-numeric:tabular-nums"><?= e(number_format($outstanding / 100, 2, ',', '.') . ' ' . ($currency === 'EUR' ? '€' : $currency)) ?></p>
                    </div>
                    <?php if ($providers === []): ?>
                        <p class="text-center text-sm text-slate-600">Online-Zahlung steht derzeit nicht zur Verfügung. Bitte wenden Sie sich direkt an uns.</p>
                    <?php else: ?>
                        <div class="space-y-3">
                            <?php foreach ($providers as $provider): ?>
                                <form method="post" action="/kaution/<?= e(rawurlencode($token)) ?>/<?= e($provider->value) ?>">
                                    <input type="hidden" name="csrf_token" value="<?= e(Csrf::token()) ?>">
                                    <?php if ($provider === OnlinePaymentProvider::PayPal): ?>
                                        <button type="submit" class="w-full rounded-md px-4 py-3 text-sm font-semibold text-slate-900 hover:opacity-90" style="background-color:#ffc439">Mit PayPal vormerken</button>
                                        <p class="mt-1 text-center text-xs text-slate-500">Der Betrag wird nur reserviert und erst bei einem Schaden eingezogen.</p>
                                    <?php else: ?>
                                        <button type="submit" class="w-full rounded-md bg-slate-900 px-4 py-3 text-sm font-semibold text-white hover:bg-slate-700">Mit Karte, Apple Pay oder Google Pay zahlen (SumUp)</button>
                                        <p class="mt-1 text-center text-xs text-slate-500">Der Betrag wird belastet und nach der Rückgabe erstattet.</p>
                                    <?php endif; ?>
                                </form>
                            <?php endforeach; ?>
                        </div>
                        <p class="text-center text-xs text-slate-400">Die Zahlung wird sicher über den jeweiligen Anbieter abgewickelt. Wir erhalten keine Karten- oder Kontodaten.</p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
