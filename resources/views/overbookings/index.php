<?php
/**
 * Overbooking overview: events with short material and suggestions.
 *
 * @var \App\Application\Overbooking\OverbookingOverview $overview
 * @var string $search
 * @var string|null $periodError
 * @var string|null $partnerRentalId
 * @var array{fetchedAt: int, results: list<array<string, mixed>>}|null $partnerResults
 * @var array<string, string> $filterQuery
 * @var bool $canPlan
 * @var bool $canSubrent
 */

use App\Infrastructure\Http\Csrf;

use function App\Infrastructure\Http\e;

$csrf = e(Csrf::token());
$input = 'mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-900';
$labelCls = 'block text-xs font-medium text-slate-600 dark:text-slate-400';
$btnSmall = 'rounded-md border border-slate-300 px-2 py-1 text-xs text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800';
$btnPrimarySmall = 'rounded-md bg-brand-600 px-2 py-1 text-xs font-medium text-white hover:bg-brand-700';
$date = static fn (\DateTimeImmutable $d): string => $d->format('d.m.Y');
$period = static fn (\DateTimeImmutable $a, \DateTimeImmutable $b): string => $a->format('Y-m-d') === $b->format('Y-m-d') ? $a->format('d.m.Y') : $a->format('d.m.Y') . ' – ' . $b->format('d.m.Y');
$money = static fn (float|string|null $v): string => $v === null ? '–' : number_format((float) $v, 2, ',', '.') . ' €';
$filterHidden = static function (array $filterQuery): string {
    $html = '';
    foreach ($filterQuery as $name => $value) {
        $html .= '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">';
    }

    return $html;
};
$rentalCount = count($overview->rentals);
?>
<div class="mb-6">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Überbuchungen</h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">
        Veranstaltungen, bei denen eingeplantes Material an mindestens einem Tag des belegten Zeitraums (Abholung bis Rückgabe) nicht reicht.
        Gezählt werden eigener Bestand, aktive Fremdanmietungen und zugesagtes Partner-Material abzüglich dessen, was andere Veranstaltungen an diesem Tag verplant haben.
    </p>
</div>

<form method="get" action="/ueberbuchungen" class="mb-6 grid grid-cols-1 gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-6 dark:border-slate-800 dark:bg-slate-900">
    <label class="<?= $labelCls ?>">Von<input type="date" name="von" value="<?= e($filterQuery['von']) ?>" class="<?= $input ?>"></label>
    <label class="<?= $labelCls ?>">Bis<input type="date" name="bis" value="<?= e($filterQuery['bis']) ?>" class="<?= $input ?>"></label>
    <label class="<?= $labelCls ?> sm:col-span-2">Suche<input type="search" name="q" value="<?= e($search) ?>" placeholder="Veranstaltung, Kunde, Ort, Artikel" class="<?= $input ?>"></label>
    <div class="flex flex-wrap items-end gap-2 sm:col-span-2">
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Anzeigen</button>
        <a href="/ueberbuchungen" class="rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Zurücksetzen</a>
    </div>
</form>

<?php if ($periodError !== null): ?>
    <p class="mb-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-800"><?= e($periodError) ?></p>
<?php endif; ?>

<p class="mb-3 text-sm text-slate-600 dark:text-slate-400">
    <?= $rentalCount === 0 ? 'Keine Überbuchungen' : ($rentalCount === 1 ? '1 Veranstaltung mit Überbuchung' : $rentalCount . ' Veranstaltungen mit Überbuchung') ?>
    im Zeitraum <?= e($period($overview->from, $overview->to)) ?>.
</p>

<?php if ($rentalCount === 0): ?>
    <div class="rounded-lg border border-slate-200 bg-white p-6 text-center text-sm text-slate-500 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400">
        Im gewählten Zeitraum reicht das Material für alle Veranstaltungen.
    </div>
<?php endif; ?>

<div class="space-y-3">
<?php foreach ($overview->rentals as $entry): ?>
    <?php
    $rental = $entry->rental;
    $showPartners = $partnerRentalId === $rental->id && $partnerResults !== null;
    $partnerLink = '/ueberbuchungen?' . http_build_query($filterQuery + ['partner' => $rental->id]) . '#rental-' . rawurlencode($rental->id);
    ?>
    <details id="rental-<?= e($rental->id) ?>" class="group rounded-lg border border-orange-200 bg-white dark:border-orange-900 dark:bg-slate-900" <?= $showPartners || $rentalCount === 1 ? 'open' : '' ?>>
        <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-3 px-4 py-3">
            <div class="min-w-0">
                <p class="font-medium text-slate-900 dark:text-slate-100">
                    <span class="mr-1 inline-block text-slate-400 transition-transform group-open:rotate-90">›</span>
                    <?= e($rental->eventName) ?>
                    <?php if ($rental->isTour): ?><span class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">Tour</span><?php endif; ?>
                </p>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    <?= e($entry->customerName) ?> · <?= e($period($rental->startDate, $rental->endDate)) ?>
                    <?php if ($rental->occupiedFrom() != $rental->startDate->setTime(0, 0) || $rental->occupiedUntil() != $rental->endDate->setTime(0, 0)): ?>
                        (belegt <?= e($period($rental->occupiedFrom(), $rental->occupiedUntil())) ?>)
                    <?php endif; ?>
                    <?= $rental->eventLocation !== null && $rental->eventLocation !== '' ? ' · ' . e($rental->eventLocation) : '' ?>
                </p>
            </div>
            <span class="rounded-full bg-orange-100 px-2.5 py-0.5 text-xs font-medium text-orange-800 dark:bg-orange-950/60 dark:text-orange-300">
                <?= count($entry->articles) ?> Artikel knapp · <?= $entry->missingPieces() ?> fehlen
            </span>
        </summary>

        <div class="space-y-4 border-t border-slate-100 px-4 py-4 dark:border-slate-800">
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <a href="/veranstaltungen/<?= e($rental->id) ?>" class="<?= $btnSmall ?>">Veranstaltung öffnen</a>
                <?php if ($canPlan): ?>
                    <a href="<?= e($partnerLink) ?>" class="<?= $btnSmall ?>">Partner nach Verfügbarkeit fragen</a>
                <?php endif; ?>
                <?php if ($canSubrent): ?>
                    <a href="/fremdanmietungen/neu?veranstaltung=<?= e($rental->id) ?>&amp;fehlmengen=1" class="<?= $btnSmall ?>">Alle Fehlmengen fremd anmieten</a>
                <?php endif; ?>
            </div>

            <?php if ($showPartners): ?>
                <section class="rounded-md border border-sky-200 bg-sky-50 p-3 text-sm dark:border-sky-900 dark:bg-sky-950/30">
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                        <p class="font-semibold text-sky-900 dark:text-sky-200">Verfügbarkeit bei Partnern (<?= e($period($rental->occupiedFrom(), $rental->occupiedUntil())) ?>)</p>
                        <span class="text-xs text-sky-800 dark:text-sky-300">
                            Stand <?= e(date('H:i', $partnerResults['fetchedAt'])) ?> Uhr ·
                            <a class="underline" href="<?= e('/ueberbuchungen?' . http_build_query($filterQuery + ['partner' => $rental->id, 'neu' => '1']) . '#rental-' . rawurlencode($rental->id)) ?>">neu abfragen</a>
                        </span>
                    </div>
                    <?php if ($partnerResults['results'] === []): ?>
                        <p class="text-sky-900 dark:text-sky-200">Es gibt keine aktiven Partnerschaften. Partner lassen sich unter <a class="underline" href="/partner">Partner</a> verbinden.</p>
                    <?php endif; ?>
                    <?php foreach ($partnerResults['results'] as $partner): ?>
                        <div class="mt-2">
                            <p class="font-medium text-slate-800 dark:text-slate-200"><?= e((string) $partner['partnerName']) ?></p>
                            <?php if ($partner['error'] !== null): ?>
                                <p class="text-xs text-red-700 dark:text-red-400">Nicht erreichbar: <?= e((string) $partner['error']) ?></p>
                            <?php else: ?>
                                <?php $anyHit = false; ?>
                                <ul class="space-y-1">
                                    <?php foreach ($entry->articles as $article): ?>
                                        <?php foreach ($partner['hits'][$article->shortage->articleId] ?? [] as $hit): ?>
                                            <?php
                                            $anyHit = true;
                                            $requestQuantity = min($hit['available'], $article->shortage->shortage());
                                            $poolLink = '/partner/' . rawurlencode((string) $partner['partnerId']) . '/materialpool?' . http_build_query([
                                                'rental' => $rental->id,
                                                'from' => $rental->occupiedFrom()->format('Y-m-d'),
                                                'to' => $rental->occupiedUntil()->format('Y-m-d'),
                                                'q' => $hit['name'],
                                                'partner_artikel' => $hit['id'],
                                                'artikel' => $article->shortage->articleId,
                                                'menge' => $requestQuantity,
                                            ]);
                                            ?>
                                            <li class="flex flex-wrap items-center justify-between gap-2">
                                                <span class="text-slate-700 dark:text-slate-300">
                                                    für <?= e($article->shortage->articleName) ?>:
                                                    <strong><?= e($hit['name']) ?></strong><?= $hit['manufacturer'] !== null ? ' (' . e($hit['manufacturer']) . ')' : '' ?>
                                                    · <?= (int) $hit['available'] ?> frei · <?= e($money($hit['dailyPrice'])) ?>/Tag
                                                </span>
                                                <a href="<?= e($poolLink) ?>" class="<?= $btnPrimarySmall ?>"><?= $requestQuantity ?> anfragen …</a>
                                            </li>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                </ul>
                                <?php if (!$anyHit): ?><p class="text-xs text-slate-500 dark:text-slate-400">Keine passenden freien Artikel gefunden (Suche nach Artikelname).</p><?php endif; ?>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>

            <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm dark:divide-slate-800" data-responsive>
                <thead class="text-left text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-2 pr-3">Artikel</th>
                        <th class="py-2 pr-3 text-right">Fehlen</th>
                        <th class="py-2 pr-3">Knappster Tag</th>
                        <th class="py-2">Vorschläge</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 align-top dark:divide-slate-800">
                <?php foreach ($entry->articles as $article): ?>
                    <?php $s = $article->shortage; ?>
                    <tr>
                        <td class="py-3 pr-3">
                            <a href="/artikel/<?= e($s->articleId) ?>" class="font-medium text-slate-800 hover:underline dark:text-slate-200"><?= e($s->articleName) ?></a>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                eingeplant <?= $s->planned ?> · eigener Bestand <?= $s->own ?><?= $s->foreign > 0 ? ' · fremd ' . $s->foreign : '' ?> · anderweitig verplant <?= $s->reservedByOthers ?>
                            </p>
                            <?php if ($article->competitors !== []): ?>
                                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Konkurrierend:</p>
                                <ul class="text-xs text-slate-600 dark:text-slate-300">
                                    <?php foreach ($article->competitors as $competitor): ?>
                                        <li><a class="hover:underline" href="/veranstaltungen/<?= e($competitor['rentalId']) ?>"><?= e($competitor['eventName']) ?></a> (<?= e($period($competitor['startDate'], $competitor['endDate'])) ?>): <?= $competitor['quantity'] ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            <?php foreach ($article->pendingPartnerRequests as $pending): ?>
                                <p class="mt-1 text-xs text-sky-700 dark:text-sky-300">Angefragt: <?= $pending['quantity'] ?> bei <a class="underline" href="/partner/anfragen/<?= e($pending['requestId']) ?>"><?= e($pending['partnerName']) ?></a> (noch offen, zählt noch nicht)</p>
                            <?php endforeach; ?>
                            <?php foreach ($article->subrentalDrafts as $draft): ?>
                                <p class="mt-1 text-xs text-sky-700 dark:text-sky-300">Entwurf <a class="underline" href="/fremdanmietungen/<?= e($draft['id']) ?>"><?= e($draft['number']) ?></a> mit <?= $draft['quantity'] ?> Stück vorhanden (zählt erst ab „bestellt“)</p>
                            <?php endforeach; ?>
                        </td>
                        <td class="py-3 pr-3 text-right font-semibold text-orange-700 dark:text-orange-400"><?= $s->shortage() ?></td>
                        <td class="py-3 pr-3 text-slate-700 dark:text-slate-300"><?= e($date($article->tightestDay)) ?></td>
                        <td class="space-y-2 py-3">
                            <div>
                                <p class="text-xs font-semibold text-slate-600 dark:text-slate-400">Alternativen</p>
                                <?php if ($article->alternatives === []): ?>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">Keine freie Alternative hinterlegt.</p>
                                <?php endif; ?>
                                <?php foreach ($article->alternatives as $alternative): ?>
                                    <div class="mt-1 flex flex-wrap items-center gap-2 text-xs">
                                        <span class="text-slate-700 dark:text-slate-300"><a class="hover:underline" href="/artikel/<?= e($alternative->articleId) ?>"><?= e($alternative->articleName) ?></a> · <?= $alternative->free ?> frei</span>
                                        <?php if ($rental->isTour): ?>
                                            <span class="text-slate-500 dark:text-slate-400">(bei Touren bitte auf der <a class="underline" href="/veranstaltungen/<?= e($rental->id) ?>">Tour</a> umplanen)</span>
                                        <?php elseif ($canPlan && $alternative->suggestedQuantity > 0): ?>
                                            <form method="post" action="/ueberbuchungen/umbuchen" class="inline-flex items-center gap-1"
                                                  data-confirm-key="overbooking.swap"
                                                  data-confirm="<?= e($alternative->suggestedQuantity . ' × ' . $s->articleName . ' in „' . $rental->eventName . '“ durch ' . $alternative->articleName . ' ersetzen?') ?>">
                                                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                                <?= $filterHidden($filterQuery) ?>
                                                <input type="hidden" name="rental_id" value="<?= e($rental->id) ?>">
                                                <input type="hidden" name="article_id" value="<?= e($s->articleId) ?>">
                                                <input type="hidden" name="alternative_id" value="<?= e($alternative->articleId) ?>">
                                                <input type="number" name="quantity" min="1" max="<?= $article->movable ?>" value="<?= $alternative->suggestedQuantity ?>" class="w-16 rounded-md border border-slate-300 px-1.5 py-0.5 text-right text-xs dark:border-slate-700 dark:bg-slate-900" aria-label="Menge">
                                                <button type="submit" class="<?= $btnPrimarySmall ?>">umbuchen</button>
                                            </form>
                                        <?php elseif ($canPlan && $article->movable === 0): ?>
                                            <span class="text-slate-500 dark:text-slate-400">(bereits alles ausgegeben)</span>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div>
                                <p class="text-xs font-semibold text-slate-600 dark:text-slate-400">Fremd anmieten</p>
                                <?php if ($article->suppliers === []): ?>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">Bisher bei keinem Lieferanten angemietet.</p>
                                <?php endif; ?>
                                <?php foreach ($article->suppliers as $supplier): ?>
                                    <div class="mt-1 flex flex-wrap items-center gap-2 text-xs">
                                        <span class="text-slate-700 dark:text-slate-300">
                                            <?= e($supplier->supplierName) ?> · zuletzt <?= e($money($supplier->unitPrice)) ?> (<?= e($supplier->pricingModeLabel) ?>,
                                            <a class="hover:underline" href="/fremdanmietungen/<?= e($supplier->subrentalId) ?>"><?= e($supplier->subrentalNumber) ?></a> vom <?= e($date($supplier->rentFrom)) ?>)
                                        </span>
                                        <?php if ($canSubrent): ?>
                                            <a href="/fremdanmietungen/neu?veranstaltung=<?= e($rental->id) ?>&amp;fehlmengen=1&amp;lieferant=<?= e($supplier->supplierId) ?>" class="<?= $btnSmall ?>">bei <?= e($supplier->supplierName) ?> anmieten …</a>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
    </details>
<?php endforeach; ?>
</div>
