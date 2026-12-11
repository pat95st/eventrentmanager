<?php
/**
 * Public offer page behind the token link (Migration 205): view, download,
 * accept (name + rental terms), decline or ask for changes. Design: see
 * public/assets/css/portal.css.
 *
 * @var \App\Application\Offer\OnlineAcceptance\OfferAcceptancePage $page
 * @var array<string, string> $errors
 * @var array<string, mixed> $old
 * @var ?string $openForm accept | decline | change
 * @var ?string $notice angenommen | abgelehnt | aenderung
 */

use App\Application\Offer\Query\OfferItemWithArticle;
use App\Domain\Offer\OfferCustomerResponseKind;
use App\Domain\Offer\OfferFreeTextItem;
use App\Infrastructure\Http\CompanyBranding;
use App\Infrastructure\Http\Csrf;

use function App\Infrastructure\Http\e;

$detail = $page->detail;
$offer = $detail->offer;
$totals = $detail->totals();
$base = '/angebot/' . rawurlencode($page->token);
$logo = CompanyBranding::darkLogoUrl() ?? CompanyBranding::logoUrl();
$company = CompanyBranding::get();
$money = static fn (float $amount): string => number_format($amount, 2, ',', '.') . ' €';
$errors ??= [];
$old ??= [];
$openForm ??= null;
$csrf = Csrf::token();
$period = $offer->startDate !== null && $offer->endDate !== null
    ? $offer->startDate->format('d.m.Y') . ($offer->endDate->format('Y-m-d') !== $offer->startDate->format('Y-m-d') ? ' – ' . $offer->endDate->format('d.m.Y') : '')
    : 'nicht festgelegt';
$noticeText = match ($notice ?? null) {
    'angenommen' => ['ok', 'Vielen Dank für Ihren Auftrag! Das Angebot ist angenommen. Die Auftragsbestätigung können Sie unten herunterladen; wir haben sie Ihnen außerdem per E-Mail geschickt.'],
    'abgelehnt' => ['warn', 'Sie haben das Angebot abgelehnt. Vielen Dank für Ihre Rückmeldung.'],
    'aenderung' => ['ok', 'Vielen Dank! Ihr Änderungswunsch ist bei uns eingegangen. Wir melden uns mit einem angepassten Angebot.'],
    default => null,
};
$changeRequests = array_values(array_filter($page->responses, static fn ($r) => $r->kind === OfferCustomerResponseKind::ChangeRequested));
?>
<!DOCTYPE html>
<html lang="de">
<head>
<?php $pageTitle = 'Angebot ' . $offer->offerNumber; require __DIR__ . '/_portal_head.php'; ?>
</head>
<body>
<header class="top">
    <div class="wrap top-inner">
        <?php if ($logo !== null): ?><img src="<?= e($logo) ?>" alt=""><?php endif; ?>
        <div class="top-title">
            <h1>Angebot <?= e($offer->offerNumber) ?></h1>
            <p><?= e($page->companyName !== '' ? $page->companyName : ($detail->customer?->displayName() ?? '')) ?></p>
        </div>
    </div>
</header>

<main class="wrap">
    <?php if ($noticeText !== null): ?>
        <div class="notice <?= e($noticeText[0]) ?>" role="status"><?= e($noticeText[1]) ?></div>
    <?php endif; ?>
    <?php if (isset($errors['general'])): ?>
        <div class="notice err" role="alert"><?= e($errors['general']) ?></div>
    <?php endif; ?>

    <section class="card">
        <dl class="facts">
            <?php if ($detail->customer !== null): ?>
                <div><dt>Kunde</dt><dd><?= e($detail->customer->displayName()) ?></dd></div>
            <?php endif; ?>
            <div><dt>Zeitraum</dt><dd><?= e($period) ?></dd></div>
            <?php if ($offer->eventLocation !== null && trim($offer->eventLocation) !== ''): ?>
                <div><dt>Ort</dt><dd><?= e($offer->eventLocation) ?></dd></div>
            <?php endif; ?>
            <?php if ($offer->validUntil !== null): ?>
                <div><dt>Gültig bis</dt><dd><?= e($offer->validUntil->format('d.m.Y')) ?></dd></div>
            <?php endif; ?>
            <div><dt>Gesamt</dt><dd><?= e($money($totals->grossTotal)) ?></dd></div>
        </dl>
        <div class="actions">
            <a class="btn" href="<?= e($base) ?>/angebot.pdf" target="_blank" rel="noopener">Angebot als PDF</a>
            <?php if ($page->orderConfirmation !== null): ?>
                <a class="btn primary" href="<?= e($base) ?>/auftragsbestaetigung.pdf" target="_blank" rel="noopener">Auftragsbestätigung <?= e($page->orderConfirmation->orderConfirmationNumber) ?> als PDF</a>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($page->acceptance !== null): ?>
        <section class="card">
            <h2>Angenommen</h2>
            <p class="small">
                Angenommen am <?= e($page->acceptance->createdAt->format('d.m.Y')) ?> um <?= e($page->acceptance->createdAt->format('H:i')) ?> Uhr
                von <?= e((string) $page->acceptance->signerName) ?>.
                <?php if ($page->termsVersion !== null): ?>
                    Bestätigt wurden die <a href="<?= e($base) ?>/vermietbedingungen" target="_blank" rel="noopener">Vermietbedingungen (Version <?= (int) $page->termsVersion->versionNumber ?>)</a>.
                <?php endif; ?>
            </p>
        </section>
    <?php elseif ($page->blockedReason !== null): ?>
        <div class="notice warn">
            <?= e($page->blockedReason) ?>
            Bei Fragen wenden Sie sich bitte an uns<?php if ($company?->phone !== null || $company?->email !== null): ?>:
                <?php if ($company?->phone !== null): ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $company->phone) ?? '') ?>"><?= e($company->phone) ?></a><?php endif; ?>
                <?php if ($company?->phone !== null && $company?->email !== null): ?> · <?php endif; ?>
                <?php if ($company?->email !== null): ?><a href="mailto:<?= e($company->email) ?>"><?= e($company->email) ?></a><?php endif; ?>
            <?php else: ?>.<?php endif; ?>
        </div>
    <?php endif; ?>

    <section class="card">
        <h2>Positionen</h2>
        <table class="lines">
            <thead>
                <tr><th>Bezeichnung</th><th class="num hide-sm">Menge</th><th class="num hide-sm">Einzelpreis</th><th class="num">Summe</th></tr>
            </thead>
            <tbody>
            <?php foreach ($detail->orderedRows() as $row): ?>
                <?php $data = $row->data; ?>
                <?php if ($data instanceof OfferItemWithArticle): ?>
                    <tr>
                        <td>
                            <span class="show-sm"><?= e($data->item->quantity . ' × ') ?></span><?= e($data->displayName()) ?>
                            <?php foreach ($detail->bundleComponents[$data->article->id] ?? [] as $component): ?>
                                <div class="note">enthält <?= (int) $component['quantity'] ?> × <?= e($component['label']) ?></div>
                            <?php endforeach; ?>
                            <?php if ($data->item->lineNote !== null && trim($data->item->lineNote) !== ''): ?><div class="note"><?= e($data->item->lineNote) ?></div><?php endif; ?>
                        </td>
                        <td class="num hide-sm"><?= (int) $data->item->quantity ?></td>
                        <td class="num hide-sm"><?= e($money((float) $data->item->unitPricePerDay)) ?></td>
                        <td class="num"><?= e($money($data->lineTotal())) ?></td>
                    </tr>
                <?php elseif ($data instanceof OfferFreeTextItem): ?>
                    <tr>
                        <td>
                            <?= e($data->description) ?>
                            <?php if (isset($detail->setContents[$data->id])): ?><div class="note"><?= e($detail->setContents[$data->id]) ?></div><?php endif; ?>
                        </td>
                        <td class="num hide-sm"><?= e(rtrim(rtrim(number_format((float) $data->quantity, 2, ',', '.'), '0'), ',')) ?></td>
                        <td class="num hide-sm"><?= e($money((float) $data->unitPrice)) ?></td>
                        <td class="num"><?= e($money($data->lineTotal())) ?></td>
                    </tr>
                <?php else: ?>
                    <tr class="section"><td colspan="4"><?= e($data->heading) ?></td></tr>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if ($detail->laborItems !== []): ?>
                <tr class="section"><td colspan="4">Arbeitszeit</td></tr>
                <?php foreach ($detail->laborItems as $labor): ?>
                    <tr>
                        <td><?= e($labor->laborTimeArticle->name) ?></td>
                        <td class="num hide-sm"><?= e(number_format((float) $labor->item->hours, 2, ',', '.') . ' ' . $labor->item->billingUnit->shortLabel()) ?></td>
                        <td class="num hide-sm"><?= e($money((float) $labor->item->unitRatePerHour)) ?></td>
                        <td class="num"><?= e($money($labor->lineTotal())) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            <?php if ($detail->saleItems !== []): ?>
                <tr class="section"><td colspan="4">Verkauf</td></tr>
                <?php foreach ($detail->saleItems as $sale): ?>
                    <tr>
                        <td><?= e($sale->displayName()) ?></td>
                        <td class="num hide-sm"><?= (int) $sale->item->quantity ?></td>
                        <td class="num hide-sm"><?= e($money((float) $sale->item->unitPrice)) ?></td>
                        <td class="num"><?= e($money($sale->lineTotal())) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
            <tfoot>
                <tr class="sum"><td colspan="3">Zwischensumme</td><td class="num"><?= e($money($totals->rentalNetTotal + $totals->freeTextTotal)) ?></td></tr>
                <?php if ($totals->accessoryFlatRateAmount > 0): ?>
                    <tr class="sum"><td colspan="3">Zubehörpauschale (<?= e(number_format((float) $offer->accessoryFlatRatePercent, 2, ',', '.')) ?> %)</td><td class="num">+<?= e($money($totals->accessoryFlatRateAmount)) ?></td></tr>
                <?php endif; ?>
                <?php if ($totals->discountAmount > 0): ?>
                    <tr class="sum"><td colspan="3">Rabatt</td><td class="num">−<?= e($money($totals->discountAmount)) ?></td></tr>
                <?php endif; ?>
                <?php if ($totals->laborTimeTotal > 0): ?>
                    <tr class="sum"><td colspan="3">Arbeitszeit</td><td class="num">+<?= e($money($totals->laborTimeTotal)) ?></td></tr>
                <?php endif; ?>
                <?php if ($totals->saleTotal > 0): ?>
                    <tr class="sum"><td colspan="3">Verkauf</td><td class="num">+<?= e($money($totals->saleTotal)) ?></td></tr>
                <?php endif; ?>
                <?php if ($totals->travelCostTotal > 0): ?>
                    <tr class="sum"><td colspan="3">Fahrtkosten</td><td class="num">+<?= e($money($totals->travelCostTotal)) ?></td></tr>
                <?php endif; ?>
                <?php if ($detail->isSmallBusiness ?? true): ?>
                    <tr class="total"><td colspan="3">Gesamtsumme</td><td class="num"><?= e($money($totals->grossTotal)) ?></td></tr>
                <?php else: ?>
                    <tr class="sum"><td colspan="3">Nettosumme</td><td class="num"><?= e($money($totals->netTotal)) ?></td></tr>
                    <tr class="sum"><td colspan="3">zzgl. <?= e(number_format((float) $detail->vatRatePercent, 2, ',', '.')) ?> % USt</td><td class="num"><?= e($money($totals->taxAmount)) ?></td></tr>
                    <tr class="total"><td colspan="3">Gesamtbetrag (brutto)</td><td class="num"><?= e($money($totals->grossTotal)) ?></td></tr>
                <?php endif; ?>
            </tfoot>
        </table>
    </section>

    <?php if ($page->canRespond()): ?>
        <section class="card" id="annehmen">
            <h2>Angebot annehmen</h2>
            <form method="post" action="<?= e($base) ?>/annehmen">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="terms_version_id" value="<?= e($page->termsVersion?->id ?? '') ?>">
                <label class="field" for="signer_name">Ihr Name</label>
                <input class="text" id="signer_name" name="signer_name" required maxlength="255" autocomplete="name"
                       value="<?= e((string) ($old['signer_name'] ?? '')) ?>" <?= $openForm === 'accept' ? 'autofocus' : '' ?>>
                <?php if (isset($errors['signer_name'])): ?><div class="field-error"><?= e($errors['signer_name']) ?></div><?php endif; ?>
                <?php if ($page->termsVersion !== null): ?>
                    <label class="check">
                        <input type="checkbox" name="terms_accepted" value="1" required <?= ($old['terms_accepted'] ?? '') === '1' ? 'checked' : '' ?>>
                        <span>Ich habe die <a href="<?= e($base) ?>/vermietbedingungen" target="_blank" rel="noopener">Vermietbedingungen (Version <?= (int) $page->termsVersion->versionNumber ?>)</a> gelesen und akzeptiere sie.</span>
                    </label>
                    <?php if (isset($errors['terms'])): ?><div class="field-error"><?= e($errors['terms']) ?></div><?php endif; ?>
                <?php endif; ?>
                <button type="submit" class="btn primary block">Angebot verbindlich annehmen (<?= e($money($totals->grossTotal)) ?>)</button>
                <p class="note">Mit dem Klick nehmen Sie das Angebot verbindlich an. Sie erhalten anschließend die Auftragsbestätigung per E-Mail.</p>
            </form>
        </section>

        <details class="more" id="aenderung" <?= $openForm === 'change' ? 'open' : '' ?>>
            <summary>Änderung wünschen</summary>
            <div class="inner">
                <form method="post" action="<?= e($base) ?>/aenderung">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <label class="field" for="change_message">Was sollen wir am Angebot ändern?</label>
                    <textarea class="text" id="change_message" name="message" required maxlength="5000"><?= e($openForm === 'change' ? (string) ($old['message'] ?? '') : '') ?></textarea>
                    <?php if ($openForm === 'change' && isset($errors['message'])): ?><div class="field-error"><?= e($errors['message']) ?></div><?php endif; ?>
                    <button type="submit" class="btn block">Änderungswunsch senden</button>
                </form>
            </div>
        </details>

        <details class="more" id="ablehnen" <?= $openForm === 'decline' ? 'open' : '' ?>>
            <summary>Angebot ablehnen</summary>
            <div class="inner">
                <form method="post" action="<?= e($base) ?>/ablehnen">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <label class="field" for="decline_message">Begründung (optional)</label>
                    <textarea class="text" id="decline_message" name="message" maxlength="5000"><?= e($openForm === 'decline' ? (string) ($old['message'] ?? '') : '') ?></textarea>
                    <?php if ($openForm === 'decline' && isset($errors['message'])): ?><div class="field-error"><?= e($errors['message']) ?></div><?php endif; ?>
                    <button type="submit" class="btn danger block">Angebot ablehnen</button>
                </form>
            </div>
        </details>
    <?php endif; ?>

    <?php if ($changeRequests !== []): ?>
        <section class="card">
            <h2>Ihre Änderungswünsche</h2>
            <?php foreach ($changeRequests as $request): ?>
                <p class="small"><span class="muted"><?= e($request->createdAt->format('d.m.Y H:i')) ?> Uhr:</span><br><?= nl2br(e((string) $request->message)) ?></p>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/_portal_footer.php'; ?>
</body>
</html>
