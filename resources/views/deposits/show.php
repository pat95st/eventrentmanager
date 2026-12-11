<?php
/** @var \App\Application\Deposit\Query\DepositDetail $detail */
/** @var \App\Domain\Customer\Customer|null $customer */
/** @var string|null $paymentUrl */
/** @var string|null $receiptId */
/** @var bool $canManage */

use App\Domain\Deposit\DepositMethod;
use App\Domain\Deposit\DepositOnlinePaymentStatus;
use App\Domain\Deposit\DepositTransactionType;
use App\Domain\Deposit\Money;
use function App\Infrastructure\Http\e;

$overview = $detail->overview;
$rental = $overview->rental;
$ledger = $overview->ledger;
$deposit = $overview->deposit;
$status = $overview->status();
$csrf = \App\Infrastructure\Http\Csrf::token();
$input = static fn (int $cents): string => $cents > 0 ? number_format($cents / 100, 2, ',', '') : '';
$card = 'rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900';
$field = 'mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700';
$label = 'block text-xs font-medium text-slate-600 dark:text-slate-400';
$primary = 'rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700';
$secondary = 'rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800';
$manualPool = $ledger->securedManually();
$now = new DateTimeImmutable();
$activeOnline = array_values(array_filter($overview->onlinePayments, static fn ($p) => $p->status->holdsMoney()));
$offsettable = $detail->offsettableInvoices();
// Damages (migrations 192/209): refunding or releasing while damages are still open
// (provisional ones included) asks for a confirmation.
$openDamages = array_values(array_filter(
    \App\Infrastructure\Http\DamageLookup::forRental($rental->id),
    static fn ($d) => $d->status->isOpen(),
));
$openDamageWarning = $openDamages !== []
    ? 'Für diese Veranstaltung ' . (count($openDamages) === 1 ? 'ist noch 1 Schaden' : 'sind noch ' . count($openDamages) . ' Schäden') . ' offen (z. B. fehlendes Zubehör, das noch nachgeliefert werden kann). '
    : '';
?>

<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <a href="/veranstaltungen/<?= e($rental->id) ?>" class="text-sm text-slate-500 hover:underline dark:text-slate-400">&larr; <?= e($rental->eventName) ?></a>
        <h1 class="mt-1 flex flex-wrap items-center gap-2 text-xl font-semibold text-slate-900 dark:text-slate-100">
            Kaution
            <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium <?= $status->badgeClasses() ?>"><?= e($status->label()) ?></span>
        </h1>
        <p class="text-sm text-slate-500 dark:text-slate-400"><?= e($customer?->displayName() ?? '') ?> · <?= e($rental->startDate->format('d.m.Y')) ?> – <?= e($rental->endDate->format('d.m.Y')) ?></p>
    </div>
    <a href="/veranstaltungen/<?= e($rental->id) ?>/schaeden" class="<?= $secondary ?>">Schäden</a>
</div>

<?php if ($receiptId !== null): ?>
    <div class="mb-4 rounded-md border border-green-200 bg-green-50 p-3 text-sm text-green-800 dark:border-green-900 dark:bg-green-950/40 dark:text-green-300">
        Buchung gespeichert. <a href="/kautionen/buchungen/<?= e($receiptId) ?>/beleg" target="_blank" class="font-medium underline">Beleg drucken</a>
    </div>
<?php endif; ?>

<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
    <div class="<?= $card ?>">
        <p class="text-xs text-slate-500 dark:text-slate-400">Erforderlich</p>
        <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900 dark:text-slate-100"><?= e($overview->formattedRequired()) ?></p>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400"><?= e($overview->requirement->source->label()) ?><?php if ($overview->requirement->articleCents > 0 && $overview->requirement->articleCents !== $overview->requirement->cents): ?> · Artikel-Kautionen: <?= e(Money::format($overview->requirement->articleCents)) ?><?php endif; ?></p>
        <?php if ($deposit?->overrideReason !== null): ?><p class="mt-1 text-xs italic text-slate-500"><?= e($deposit->overrideReason) ?></p><?php endif; ?>
    </div>
    <div class="<?= $card ?>">
        <p class="text-xs text-slate-500 dark:text-slate-400">Hinterlegt</p>
        <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900 dark:text-slate-100"><?= e($overview->formattedSecured()) ?></p>
        <?php if ($activeOnline !== []): ?><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">davon online: <?= e(Money::format(array_sum(array_map(static fn ($p) => $ledger->remainingOf($p), $activeOnline)))) ?></p><?php endif; ?>
    </div>
    <div class="<?= $card ?>">
        <p class="text-xs text-slate-500 dark:text-slate-400">Noch offen</p>
        <p class="mt-1 text-2xl font-semibold tabular-nums <?= $overview->outstandingCents() > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-slate-900 dark:text-slate-100' ?>"><?= e($overview->formattedOutstanding()) ?></p>
        <?php if ($overview->materialReturned && $overview->securedCents() > 0): ?><p class="mt-1 text-xs text-amber-700 dark:text-amber-400">Material vollständig zurück – Kaution erstatten oder verrechnen.</p><?php endif; ?>
    </div>
</div>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <div class="<?= $card ?>">
            <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Buchungen</h2>
            <?php if ($ledger->isEmpty()): ?>
                <p class="text-sm text-slate-500 dark:text-slate-400">Noch keine Buchungen.</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
                        <thead class="text-left text-xs font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">
                            <tr><th class="py-2 pr-3">Datum</th><th class="py-2 pr-3">Vorgang</th><th class="py-2 pr-3">Zahlungsart</th><th class="py-2 pr-3 text-right">Betrag</th><th class="py-2 pr-3">Details</th><th class="py-2"></th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <?php foreach ($ledger->transactions() as $transaction): ?>
                                <?php $reversed = $ledger->isReversed($transaction->id); $isReversal = $transaction->type === DepositTransactionType::Reversal; ?>
                                <tr class="<?= $reversed || $isReversal ? 'text-slate-400 dark:text-slate-500' : 'text-slate-700 dark:text-slate-300' ?>">
                                    <td class="whitespace-nowrap py-2 pr-3"><?= e($transaction->bookedOn->format('d.m.Y')) ?></td>
                                    <td class="py-2 pr-3">
                                        <span class="<?= $reversed ? 'line-through' : '' ?>"><?= e($transaction->type->label()) ?></span>
                                        <?php if ($isReversal && $transaction->reversesId !== null): ?><span class="block text-xs">von <?= e($ledger->find($transaction->reversesId)?->type->label() ?? '') ?></span><?php endif; ?>
                                    </td>
                                    <td class="py-2 pr-3"><?= e($transaction->method?->label() ?? '–') ?></td>
                                    <td class="whitespace-nowrap py-2 pr-3 text-right tabular-nums <?= $reversed ? 'line-through' : '' ?>"><?= $transaction->type->sign() < 0 && !$isReversal ? '−' : '' ?><?= e(Money::format($transaction->cents())) ?></td>
                                    <td class="py-2 pr-3 text-xs">
                                        <?php if ($transaction->invoiceId !== null): ?><a href="/rechnungen/<?= e($transaction->invoiceId) ?>" class="text-brand-700 hover:underline dark:text-brand-400">Rechnung</a><?php endif; ?>
                                        <?= $transaction->reference !== null ? e($transaction->reference) : '' ?>
                                        <?php if ($transaction->note !== null): ?><span class="block"><?= e($transaction->note) ?></span><?php endif; ?>
                                        <?php if ($transaction->createdByName !== null): ?><span class="block text-slate-400"><?= e($transaction->createdByName) ?></span><?php endif; ?>
                                    </td>
                                    <td class="whitespace-nowrap py-2 text-right">
                                        <?php if (in_array($transaction->type, [DepositTransactionType::Collected, DepositTransactionType::Refunded], true) && !$reversed): ?>
                                            <a href="/kautionen/buchungen/<?= e($transaction->id) ?>/beleg" target="_blank" class="text-xs text-brand-700 hover:underline dark:text-brand-400">Beleg</a>
                                        <?php endif; ?>
                                        <?php if ($canManage && $transaction->isReversible() && !$reversed): ?>
                                            <form method="post" action="/kautionen/buchungen/<?= e($transaction->id) ?>/stornieren" class="inline" data-confirm-key="deposits.transaction.reverse" data-confirm-style="danger" data-confirm="Buchung wirklich stornieren? Es wird eine Gegenbuchung angelegt.">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                                <button type="submit" class="ml-2 text-xs text-red-600 hover:underline dark:text-red-400">Stornieren</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($overview->onlinePayments !== []): ?>
            <div class="<?= $card ?>">
                <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Online-Kautionen</h2>
                <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                    <?php foreach ($overview->onlinePayments as $payment): ?>
                        <?php $remaining = $ledger->remainingOf($payment); ?>
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <div>
                                <span class="font-medium text-slate-800 dark:text-slate-200"><?= e($payment->method()->label()) ?></span>
                                <span class="ml-1 inline-flex rounded-full px-2 py-0.5 text-xs font-medium <?= $payment->status->badgeClasses() ?>"><?= e($payment->status->label()) ?></span>
                                <span class="block text-xs text-slate-500"><?= e($payment->createdAt->format('d.m.Y H:i')) ?> · <?= e(Money::format((int) Money::toCents($payment->amount))) ?><?= $payment->status->holdsMoney() ? ' · verfügbar ' . e(Money::format($remaining)) : '' ?><?= $payment->expiresAt !== null && $payment->status === DepositOnlinePaymentStatus::Authorized ? ' · gültig bis ' . e($payment->expiresAt->format('d.m.Y')) : '' ?><?= $payment->failureReason !== null ? ' · ' . e($payment->failureReason) : '' ?></span>
                                <?php if ($payment->isExpired($now)): ?><span class="block text-xs text-red-600 dark:text-red-400">Die Vorautorisierung ist abgelaufen – PayPal hält den Betrag nicht mehr.</span><?php endif; ?>
                            </div>
                            <?php if ($canManage && $payment->status === DepositOnlinePaymentStatus::Authorized): ?>
                                <form method="post" action="/kautionen/online/<?= e($payment->id) ?>/freigeben" data-confirm-key="deposits.online.release" data-confirm="<?= e($openDamageWarning) ?>Vorautorisierung freigeben? Der Kunde wird nicht belastet.">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                    <button type="submit" class="<?= $secondary ?>">Freigeben</button>
                                </form>
                            <?php elseif ($canManage && $payment->status === DepositOnlinePaymentStatus::Completed && $remaining > 0): ?>
                                <form method="post" action="/kautionen/online/<?= e($payment->id) ?>/erstatten" class="flex items-center gap-2" data-confirm-key="deposits.online.refund" data-confirm="<?= e($openDamageWarning) ?>Betrag jetzt über SumUp an den Kunden erstatten?">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                    <input type="text" name="amount" inputmode="decimal" value="<?= e($input($remaining)) ?>" class="w-28 rounded-md border border-slate-300 px-2 py-1.5 text-right text-sm dark:border-slate-700" aria-label="Betrag">
                                    <button type="submit" class="<?= $secondary ?>">Erstatten</button>
                                </form>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($canManage && $detail->invoices !== []): ?>
            <div class="<?= $card ?>">
                <h2 class="mb-1 text-sm font-semibold text-slate-700 dark:text-slate-300">Mit Schadensabrechnung verrechnen</h2>
                <ul class="mb-3 text-sm text-slate-600 dark:text-slate-400">
                    <?php foreach ($detail->invoices as $option): ?>
                        <li><a href="/rechnungen/<?= e($option->invoice->id) ?>" class="text-brand-700 hover:underline dark:text-brand-400"><?= e($option->label()) ?></a> · <?= e($option->invoice->status->label()) ?> · offen <?= e(Money::format($option->openCents)) ?><?= $option->offsetCents > 0 ? ' · verrechnet ' . e(Money::format($option->offsetCents)) : '' ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($offsettable === [] || $overview->securedCents() <= 0): ?>
                    <p class="text-sm text-slate-500 dark:text-slate-400">Verrechnen lässt sich eine Schadensabrechnung (Entwurf oder versendet) mit offenem Betrag, solange eine Kaution hinterlegt ist.</p>
                <?php else: ?>
                    <?php $first = $offsettable[0]; ?>
                    <form method="post" action="/veranstaltungen/<?= e($rental->id) ?>/kaution/verrechnen" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <label class="<?= $label ?>">Rechnung
                            <select name="invoice_id" class="<?= $field ?>">
                                <?php foreach ($offsettable as $option): ?><option value="<?= e($option->invoice->id) ?>"><?= e($option->label()) ?> (offen <?= e(Money::format($option->openCents)) ?>)</option><?php endforeach; ?>
                            </select>
                        </label>
                        <label class="<?= $label ?>">Aus
                            <select name="pool" class="<?= $field ?>">
                                <?php if ($manualPool > 0): ?><option value="manual">Kassierte Kaution (<?= e(Money::format($manualPool)) ?>)</option><?php endif; ?>
                                <?php foreach ($activeOnline as $payment): ?><option value="<?= e($payment->id) ?>"><?= e($payment->method()->label()) ?> (<?= e(Money::format($ledger->remainingOf($payment))) ?>)</option><?php endforeach; ?>
                            </select>
                        </label>
                        <label class="<?= $label ?>">Betrag (€)
                            <input type="text" name="amount" inputmode="decimal" value="<?= e($input(min($first->openCents, $overview->securedCents()))) ?>" class="<?= $field ?>">
                        </label>
                        <label class="<?= $label ?>">Notiz
                            <input type="text" name="note" maxlength="500" class="<?= $field ?>">
                        </label>
                        <div class="sm:col-span-2">
                            <p class="mb-2 text-xs text-slate-500 dark:text-slate-400">Die Rechnung zeigt danach „abzüglich verrechnete Kaution“ und den noch zu zahlenden Betrag. Eine PayPal-Vorautorisierung wird dabei eingezogen, der Rest freigegeben. Ist eine versendete Rechnung danach vollständig gedeckt, wird sie als bezahlt markiert.</p>
                            <button type="submit" class="<?= $primary ?>">Verrechnen</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="space-y-6">
        <div class="<?= $card ?>">
            <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Kaution kassieren</h2>
            <form method="post" action="/veranstaltungen/<?= e($rental->id) ?>/kaution/kassieren" class="space-y-3">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <label class="<?= $label ?>">Betrag (€)
                    <input type="text" name="amount" inputmode="decimal" required value="<?= e($input($overview->outstandingCents())) ?>" class="<?= $field ?>">
                </label>
                <label class="<?= $label ?>">Zahlungsart
                    <select name="method" class="<?= $field ?>">
                        <?php foreach (DepositMethod::manualCases() as $method): ?><option value="<?= e($method->value) ?>"><?= e($method->label()) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="<?= $label ?>">Datum
                    <input type="date" name="booked_on" value="<?= e($now->format('Y-m-d')) ?>" class="<?= $field ?>">
                </label>
                <label class="<?= $label ?>">Referenz (z. B. Beleg-Nr.)
                    <input type="text" name="reference" maxlength="255" class="<?= $field ?>">
                </label>
                <label class="<?= $label ?>">Notiz
                    <input type="text" name="note" maxlength="500" class="<?= $field ?>">
                </label>
                <button type="submit" class="<?= $primary ?>">Als kassiert erfassen</button>
            </form>
        </div>

        <?php if ($detail->onlinePaymentAvailable && ($overview->outstandingCents() > 0 || $paymentUrl !== null)): ?>
            <div class="<?= $card ?>">
                <h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">Online-Zahlungslink</h2>
                <?php if ($paymentUrl !== null): ?>
                    <input type="text" readonly value="<?= e($paymentUrl) ?>" class="<?= $field ?> font-mono text-xs" onclick="this.select()" aria-label="Zahlungslink">
                    <div class="mt-2 flex flex-wrap gap-2">
                        <?php if ($customer?->email !== null && $customer->email !== ''): ?>
                            <a class="<?= $secondary ?>" href="mailto:<?= e(rawurlencode($customer->email)) ?>?subject=<?= e(rawurlencode('Kaution ' . $rental->eventName)) ?>&amp;body=<?= e(rawurlencode("Guten Tag,\n\nbitte hinterlegen Sie die Kaution für „" . $rental->eventName . "“ über folgenden Link:\n" . $paymentUrl . "\n\nVielen Dank!")) ?>">Per E-Mail senden</a>
                        <?php endif; ?>
                        <form method="post" action="/veranstaltungen/<?= e($rental->id) ?>/kaution/zahlungslink" data-confirm-key="deposits.link.renew" data-confirm="Neuen Link erzeugen? Der bisherige Link funktioniert dann nicht mehr.">
                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                            <input type="hidden" name="renew" value="1">
                            <button type="submit" class="<?= $secondary ?>">Neuer Link</button>
                        </form>
                    </div>
                    <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">PayPal merkt den Betrag nur vor (29 Tage), SumUp belastet ihn sofort.</p>
                <?php else: ?>
                    <p class="mb-2 text-xs text-slate-500 dark:text-slate-400">Der Kunde kann die offene Kaution per PayPal (Vorautorisierung) oder SumUp online hinterlegen.</p>
                    <form method="post" action="/veranstaltungen/<?= e($rental->id) ?>/kaution/zahlungslink">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <button type="submit" class="<?= $secondary ?>">Zahlungslink erzeugen</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($canManage): ?>
            <div class="<?= $card ?>">
                <h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">Kaution erstatten</h2>
                <?php if ($manualPool <= 0): ?>
                    <p class="text-sm text-slate-500 dark:text-slate-400">Es ist keine bar, per Überweisung oder am Terminal kassierte Kaution offen.</p>
                <?php else: ?>
                    <p class="mb-3 rounded-md bg-amber-50 p-2 text-xs text-amber-800 dark:bg-amber-950/40 dark:text-amber-300"><?= e($detail->settings->refundHintText()) ?></p>
                    <?php if ($openDamages !== []): ?>
                        <p class="mb-3 rounded-md bg-orange-50 p-2 text-xs text-orange-800 ring-1 ring-inset ring-orange-300 dark:bg-orange-950/40 dark:text-orange-300 dark:ring-orange-700">
                            <?= e($openDamageWarning) ?><a href="/veranstaltungen/<?= e($rental->id) ?>/schaeden" class="underline">Schäden ansehen</a> – ggf. erst abrechnen und mit der Kaution verrechnen.
                        </p>
                    <?php endif; ?>
                    <form method="post" action="/veranstaltungen/<?= e($rental->id) ?>/kaution/erstatten" class="space-y-3"<?php if ($openDamages !== []): ?> data-confirm-key="deposits.refund.open_damages" data-confirm-style="danger" data-confirm="<?= e($openDamageWarning) ?>Kaution trotzdem erstatten?"<?php endif; ?>>
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <label class="<?= $label ?>">Betrag (€)
                            <input type="text" name="amount" inputmode="decimal" required value="<?= e($input($manualPool)) ?>" class="<?= $field ?>">
                        </label>
                        <label class="<?= $label ?>">Zahlungsart
                            <select name="method" class="<?= $field ?>">
                                <?php foreach (DepositMethod::manualCases() as $method): ?><option value="<?= e($method->value) ?>"><?= e($method->label()) ?></option><?php endforeach; ?>
                            </select>
                        </label>
                        <label class="<?= $label ?>">Datum
                            <input type="date" name="booked_on" value="<?= e($now->format('Y-m-d')) ?>" class="<?= $field ?>">
                        </label>
                        <label class="<?= $label ?>">Notiz
                            <input type="text" name="note" maxlength="500" class="<?= $field ?>">
                        </label>
                        <button type="submit" class="<?= $primary ?>">Erstattung erfassen</button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="<?= $card ?>">
                <h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">Betrag festlegen</h2>
                <form method="post" action="/veranstaltungen/<?= e($rental->id) ?>/kaution/betrag" class="space-y-3">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <label class="<?= $label ?>">Manueller Betrag (€, leer = berechnen)
                        <input type="text" name="amount" inputmode="decimal" value="<?= e($deposit?->amountOverride !== null ? number_format((float) $deposit->amountOverride, 2, ',', '') : '') ?>" class="<?= $field ?>">
                    </label>
                    <label class="<?= $label ?>">Begründung
                        <input type="text" name="reason" maxlength="500" value="<?= e($deposit?->overrideReason ?? '') ?>" class="<?= $field ?>">
                    </label>
                    <button type="submit" class="<?= $secondary ?>">Speichern</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>
