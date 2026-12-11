<?php
/** @var \App\Application\Article\Query\InventoryNumberContext $context */
/** @var \App\Domain\Supplier\Supplier|null $supplier */
/** @var \App\Application\Rental\Query\RentalHistoryEntry[] $rentalHistory */
/** @var int $rmaCount */
/** @var \App\Application\Inspection\UnitInspectionState[] $inspectionStates */
/** @var \App\Domain\Printing\LabelPrinter[] $labelPrinters */
/** @var \App\Domain\Sale\Sale|null $sale */
/** @var \App\Domain\Customer\Customer|null $saleCustomer */
/** @var \App\Domain\Customer\Customer[] $customers */
/** @var array<string, string> $saleErrors */
/** @var \App\Domain\Depreciation\DepreciationSchedule|null $depreciation */
/** @var \App\Application\Network\Query\ArticleNetworkOverview|null $networkOverview Netzwerke (Migration 155) */
$networkOverview ??= null;

use App\Domain\Article\ArticleDisplayName;
use function App\Infrastructure\Http\e;

$inv = $context->inventoryNumber;
$article = $context->article;
$today = new DateTimeImmutable('today');
$effectivePrice = $inv->effectivePurchasePrice($article->purchasePrice);
?>

<div class="mb-6">
    <a href="/artikel/<?= e($article->id) ?>" class="text-sm text-slate-500 hover:underline dark:text-slate-400">&larr; <?= e(ArticleDisplayName::of($article, $context->manufacturer)) ?></a>
    <h1 class="mt-1 font-mono text-xl font-semibold text-slate-900 dark:text-slate-100">
        <?= e($inv->number) ?>
        <?php if ($sale !== null): ?>
            <span class="ml-2 inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600 ring-1 ring-slate-300 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-600">
                Verkauft am <?= e($sale->soldAt->format('d.m.Y')) ?> für <?= e(number_format((float) $sale->salePrice, 2, ',', '.')) ?> €
            </span>
        <?php endif; ?>
        <?php if ($inv->isRetired()): ?>
            <span class="ml-2 inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-medium text-red-700 ring-1 ring-red-300 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-700">
                Ausgemustert am <?= e($inv->retiredAt?->format('d.m.Y') ?? '') ?><?= $inv->retirementType !== null ? ' · ' . e($inv->retirementType->label()) : '' ?>
            </span>
        <?php endif; ?>
    </h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">
        <?= e(ArticleDisplayName::of($article, $context->manufacturer)) ?>
    </p>
</div>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
    <div class="lg:col-span-2 space-y-6">
        <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Details</h2>
            <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs text-slate-400 dark:text-slate-500">Angeschafft</dt>
                    <dd class="font-mono text-slate-800 dark:text-slate-200"><?= $inv->acquisitionDate !== null ? e($inv->acquisitionDate->format('d.m.Y')) : '–' ?></dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-400 dark:text-slate-500">Lieferant</dt>
                    <dd class="text-slate-800 dark:text-slate-200">
                        <?php if ($supplier !== null): ?>
                            <a href="/lieferanten/<?= e($supplier->id) ?>/bearbeiten" class="text-brand-700 hover:underline dark:text-brand-400"><?= e($supplier->name) ?></a>
                        <?php else: ?>
                            –
                        <?php endif; ?>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-400 dark:text-slate-500">Einkaufspreis</dt>
                    <dd class="font-mono text-slate-800 dark:text-slate-200">
                        <?= $effectivePrice !== null ? e($effectivePrice) . ' €' : '–' ?>
                        <?php if ($inv->purchasePriceOverride !== null): ?>
                            <span class="ml-1 text-xs font-normal text-slate-400 dark:text-slate-500">(abweichend vom Artikel)</span>
                        <?php endif; ?>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-400 dark:text-slate-500">Soll-Lager</dt>
                    <dd class="text-slate-800 dark:text-slate-200"><?= isset($warehouseName) && $warehouseName !== null ? e($warehouseName) : '–' ?></dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-400 dark:text-slate-500">Lagerort</dt>
                    <dd class="text-slate-800 dark:text-slate-200"><?= $inv->storageLocation !== null ? e($inv->storageLocation) : '–' ?></dd>
                </div>
                <?php if ($article->hasFirmware): ?>
                    <div>
                        <dt class="text-xs text-slate-400 dark:text-slate-500">Installierte Firmware-Version</dt>
                        <dd class="text-slate-800 dark:text-slate-200">
                            <?php if ($context->installedFirmwareVersion !== null): ?>
                                <span class="font-mono"><?= e($context->installedFirmwareVersion->version) ?></span>
                                <?php if ($context->firmwareOutdated): ?>
                                    <span class="ml-1 inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800 ring-1 ring-inset ring-amber-300 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-700">Update verfügbar</span>
                                <?php endif; ?>
                            <?php else: ?>
                                –
                            <?php endif; ?>
                        </dd>
                    </div>
                <?php endif; ?>
                <div>
                    <dt class="text-xs text-slate-400 dark:text-slate-500">RMA-Vorgänge</dt>
                    <dd class="text-slate-800 dark:text-slate-200">
                        <a href="/inventurnummern/<?= e($inv->id) ?>/rma" class="text-brand-700 hover:underline dark:text-brand-400">
                            <?= $rmaCount > 0 ? $rmaCount . ' Vorgänge ansehen' : 'Keine Vorgänge — RMA anlegen' ?>
                        </a>
                    </dd>
                </div>
                <?php /** @var \App\Application\Inspection\UnitInspectionState[] $inspectionStates Prüfungen (Migration 190) */ ?>
                <div>
                    <dt class="text-xs text-slate-400 dark:text-slate-500">Prüfungen</dt>
                    <dd class="space-y-1 text-slate-800 dark:text-slate-200">
                        <?php foreach ($inspectionStates ?? [] as $inspectionState): ?>
                            <div>
                                <a href="/inventurnummern/<?= e($inv->id) ?>/pruefungen?typ=<?= e($inspectionState->type->id) ?>" class="text-brand-700 hover:underline dark:text-brand-400"><?= e($inspectionState->type->name) ?></a>
                                <span class="ml-1 inline-flex items-center rounded-full <?= $inspectionState->status->badgeClasses() ?> px-2 py-0.5 text-xs font-medium"><?= e($inspectionState->status->label()) ?></span>
                                <?php if ($inspectionState->dueDate() !== null): ?><span class="text-xs text-slate-500 dark:text-slate-400">fällig <?= e($inspectionState->dueDate()->format('d.m.Y')) ?></span><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <a href="/inventurnummern/<?= e($inv->id) ?>/pruefungen" class="text-xs text-brand-700 hover:underline dark:text-brand-400"><?= ($inspectionStates ?? []) === [] ? 'Keine Prüfungen zugeordnet — Verlauf ansehen' : 'Alle Prüfungen ansehen' ?></a>
                    </dd>
                </div>
                <?php $routineStates = \App\Infrastructure\Http\RoutineMaintenanceLookup::statesForUnit($inv); /* Routine-Wartungen (Migration 208) */ ?>
                <?php if ($routineStates !== [] || \App\Infrastructure\Http\RoutineMaintenanceLookup::countersForUnit($inv) !== []): ?>
                    <div>
                        <dt class="text-xs text-slate-400 dark:text-slate-500">Routine-Wartungen</dt>
                        <dd class="space-y-1 text-slate-800 dark:text-slate-200">
                            <?php foreach ($routineStates as $routineState): ?>
                                <div>
                                    <?= e($routineState->template->name) ?>
                                    <span class="ml-1 inline-flex items-center rounded-full <?= $routineState->status()->badgeClasses() ?> px-2 py-0.5 text-xs font-medium"><?= e($routineState->status()->label()) ?></span>
                                    <span class="text-xs text-slate-500 dark:text-slate-400"><?= e($routineState->progress->describe()) ?></span>
                                </div>
                            <?php endforeach; ?>
                            <a href="/inventurnummern/<?= e($inv->id) ?>/routine-wartungen" class="text-xs text-brand-700 hover:underline dark:text-brand-400">Zählerstände und Wartungen ansehen</a>
                        </dd>
                    </div>
                <?php endif; ?>
            </dl>
        </div>

        <?php if ($networkOverview !== null && ($networkOverview->hasInterfaces() || $networkOverview->assignmentsFor($inv->id) !== [])): ?>
            <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300">Netzwerk</h2>
                    <a href="/artikel/<?= e($article->id) ?>?edit_inventory=<?= e($inv->id) ?>" class="text-xs font-medium text-brand-700 hover:underline dark:text-brand-400">Adressen bearbeiten</a>
                </div>
                <?php if ($networkOverview->settings?->requiresDhcp): ?>
                    <p class="mb-2 text-xs text-amber-700 dark:text-amber-400">Gerät benötigt zwingend einen DHCP-Server – IP-Adresse als DHCP-Reservierung einrichten.</p>
                <?php endif; ?>
                <?php if ($networkOverview->assignmentsFor($inv->id) === []): ?>
                    <p class="text-sm text-slate-500 dark:text-slate-400">Noch keine Adressen erfasst.</p>
                <?php else: ?>
                    <?= \App\Infrastructure\Http\View::render('networks/_assignment-list', ['assignments' => $networkOverview->assignmentsFor($inv->id), 'networks' => $networkOverview->networks, 'compact' => false]) ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php $depreciation = $depreciation ?? null; ?>
        <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300">Abschreibung (AfA)</h2>
                <?php if ($depreciation !== null): ?>
                    <span class="text-xs text-slate-400 dark:text-slate-500">
                        <?= $depreciation->lowValueAsset
                            ? 'Geringwertiges Wirtschaftsgut — Sofortabschreibung im Anschaffungsjahr'
                            : 'Linear über ' . $depreciation->usefulLifeYears . ' ' . ($depreciation->usefulLifeYears === 1 ? 'Jahr' : 'Jahre') ?>
                    </span>
                <?php endif; ?>
            </div>

            <?php if ($depreciation === null): ?>
                <p class="text-sm text-slate-500 dark:text-slate-400">
                    Für die Abschreibung werden Anschaffungsdatum und Einkaufspreis benötigt.
                    <a href="/artikel/<?= e($article->id) ?>?edit_inventory=<?= e($inv->id) ?>" class="text-brand-700 hover:underline dark:text-brand-400">Angaben ergänzen</a>
                </p>
            <?php else: ?>
                <?php
                $afaYear = (int) $today->format('Y');
                $afaMoney = static fn (float $v): string => number_format($v, 2, ',', '.');
                ?>
                <dl class="mb-4 grid grid-cols-1 gap-4 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-xs text-slate-400 dark:text-slate-500">Anschaffungskosten</dt>
                        <dd class="font-mono text-slate-800 dark:text-slate-200"><?= $afaMoney($depreciation->cost) ?> €</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-400 dark:text-slate-500">Abschreibung <?= $afaYear ?></dt>
                        <dd class="font-mono text-slate-800 dark:text-slate-200"><?= $afaMoney($depreciation->amountIn($afaYear)) ?> €</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-400 dark:text-slate-500">Restbuchwert Ende <?= $afaYear ?></dt>
                        <dd class="font-mono text-slate-800 dark:text-slate-200"><?= $afaMoney($depreciation->bookValueAtEndOf($afaYear)) ?> €</dd>
                    </div>
                </dl>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm" data-responsive>
                        <thead class="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500 dark:border-slate-800 dark:text-slate-400">
                            <tr>
                                <th class="py-2 pr-4 text-left">Jahr</th>
                                <th class="whitespace-nowrap px-4 py-2 text-right">Abschreibung</th>
                                <th class="whitespace-nowrap py-2 pl-4 text-right">Restbuchwert 31.12.</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <?php foreach ($depreciation->years as $afaEntry): ?>
                                <tr class="<?= $afaEntry->year === $afaYear ? 'bg-brand-50 dark:bg-brand-950/40' : '' ?>">
                                    <td class="py-2 pr-4 text-slate-700 dark:text-slate-300">
                                        <?= $afaEntry->year ?>
                                        <?php if ($afaEntry->year === $afaYear): ?><span class="text-xs text-slate-400 dark:text-slate-500">(aktuell)</span><?php endif; ?>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums text-slate-800 dark:text-slate-200">
                                        <?= $afaMoney($afaEntry->amount) ?> €
                                        <?php if ($depreciation->disposalDate !== null && $afaEntry->year === (int) $depreciation->disposalDate->format('Y')): ?>
                                            <span class="block text-xs text-slate-400 dark:text-slate-500">Verkauf: Restbuchwert <?= $afaMoney($afaEntry->disposal) ?> € ausgebucht</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="whitespace-nowrap py-2 pl-4 text-right tabular-nums text-slate-800 dark:text-slate-200"><?= $afaMoney($afaEntry->bookValueEnd) ?> €</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (\App\Infrastructure\Http\Auth\CurrentUser::get()?->has(\App\Domain\User\Permission::Administration)): ?>
                    <p class="mt-3 text-xs text-slate-400 dark:text-slate-500">
                        Berechnung laut <a href="/einstellungen/abschreibungen" class="text-brand-700 hover:underline dark:text-brand-400">Einstellungen › Abschreibungen</a> ·
                        <a href="/berichte/abschreibungen" class="text-brand-700 hover:underline dark:text-brand-400">Alle Abschreibungen</a>
                    </p>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Veranstaltungshistorie</h2>

            <?php if ($rentalHistory === []): ?>
                <p class="text-sm text-slate-500 dark:text-slate-400">Diese Inventurnummer wurde noch keiner Veranstaltung zugeordnet.</p>
            <?php else: ?>
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    <?php foreach ($rentalHistory as $entry): ?>
                        <?php
                        $rental = $entry->rental;
                        if ($rental->endDate < $today) {
                            $statusLabel = 'Vergangen';
                            $statusClasses = 'bg-slate-100 text-slate-600 ring-1 ring-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:ring-slate-700';
                        } elseif ($rental->startDate > $today) {
                            $statusLabel = 'Kommend';
                            $statusClasses = 'bg-brand-50 text-brand-700 ring-1 ring-brand-200 dark:bg-brand-950/40 dark:text-brand-400 dark:ring-brand-800';
                        } else {
                            $statusLabel = 'Aktuell';
                            $statusClasses = 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-300 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-700';
                        }
                        ?>
                        <a href="/veranstaltungen/<?= e($rental->id) ?>" class="flex flex-wrap items-center justify-between gap-2 py-3 hover:bg-slate-50 dark:hover:bg-slate-800">
                            <div>
                                <p class="text-sm font-medium text-slate-800 dark:text-slate-200"><?= e($rental->eventName) ?></p>
                                <p class="text-xs text-slate-400 dark:text-slate-500">
                                    <?= e($entry->customer->displayName()) ?> ·
                                    <?= e($rental->startDate->format('d.m.Y')) ?> – <?= e($rental->endDate->format('d.m.Y')) ?>
                                </p>
                            </div>
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium <?= $statusClasses ?>"><?= e($statusLabel) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="space-y-4">
        <?php if (\App\Infrastructure\Http\DamageLookup::isAvailable()): ?>
            <?php require __DIR__ . '/../damages/_unit_panel.php'; ?>
        <?php endif; ?>
        <?php if (\App\Infrastructure\Http\CurrentValueLookup::isAvailable()): ?>
            <?php
            $articleFixedValue = \App\Infrastructure\Http\CurrentValueLookup::articleFixedValue($article->id);
            $aiAvailable = \App\Infrastructure\Http\CurrentValueLookup::isAiAvailable();
            ?>
            <div class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
                <h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">Zeitwert (Versicherung)</h2>
                <p class="mb-3 text-slate-600 dark:text-slate-400">
                    <?php if ($inv->currentValue !== null): ?>
                        <span class="font-semibold tabular-nums text-slate-800 dark:text-slate-200"><?= e(number_format((float) $inv->currentValue, 2, ',', '.')) ?> €</span>
                        <span class="text-xs text-slate-400 dark:text-slate-500">
                            (<?= $inv->isCurrentValueAiEstimate() ? 'per KI geschätzt' : 'händisch' ?><?= $inv->currentValueUpdatedAt !== null ? ' am ' . e($inv->currentValueUpdatedAt->format('d.m.Y')) : '' ?>)
                        </span>
                        <?php if ($inv->currentValueNote !== null): ?>
                            <span class="mt-1 block text-xs italic text-slate-500 dark:text-slate-400"><?= e($inv->currentValueNote) ?></span>
                        <?php endif; ?>
                    <?php elseif ($articleFixedValue !== null): ?>
                        <span class="font-semibold tabular-nums text-slate-800 dark:text-slate-200"><?= e(number_format((float) $articleFixedValue, 2, ',', '.')) ?> €</span>
                        <span class="text-xs text-slate-400 dark:text-slate-500">(fester Zeitwert des Artikels)</span>
                    <?php else: ?>
                        Noch kein Zeitwert erfasst.
                    <?php endif; ?>
                </p>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="/artikel/<?= e($article->id) ?>?edit_inventory=<?= e($inv->id) ?>" class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">Bearbeiten</a>
                    <?php if ($aiAvailable): ?>
                        <form method="post" action="/inventurnummern/<?= e($inv->id) ?>/zeitwert/ki">
                            <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">
                            <button type="submit" class="rounded-md border border-violet-300 bg-white px-3 py-2 text-sm font-medium text-violet-700 hover:bg-violet-50 dark:border-violet-800 dark:bg-slate-900 dark:text-violet-300 dark:hover:bg-violet-950/40">
                                Per KI schätzen
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php if (!$aiAvailable): ?>
                    <p class="mt-2 text-xs text-slate-400 dark:text-slate-500">KI-Schätzung: OpenAI-API-Schlüssel unter Einstellungen › KI-Werbebilder hinterlegen.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">Etikett drucken</h2>
            <?php if ($labelPrinters === []): ?>
                <p class="text-slate-500 dark:text-slate-400">
                    Kein Etikettendrucker konfiguriert. Bitte in den
                    <a href="/einstellungen/etikettendrucker" class="text-brand-700 underline dark:text-brand-400">Admin-Einstellungen</a>
                    einen Drucker hinzufügen.
                </p>
            <?php else: ?>
                <form method="post" action="/inventurnummern/<?= e($inv->id) ?>/etikett-drucken" class="space-y-3">
                    <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">
                    <div>
                        <label for="printer_id" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Drucker</label>
                        <select id="printer_id" name="printer_id" required
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
                            <?php foreach ($labelPrinters as $printer): ?>
                                <option value="<?= e($printer->id) ?>"><?= e($printer->name) ?> (<?= e((string) $printer->tapeWidthMm) ?>&nbsp;mm)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">
                        Etikett drucken
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">Verkauf</h2>
            <?php if ($sale !== null): ?>
                <dl class="space-y-2 text-sm">
                    <div>
                        <dt class="text-xs text-slate-400 dark:text-slate-500">Verkauft am</dt>
                        <dd class="text-slate-800 dark:text-slate-200"><?= e($sale->soldAt->format('d.m.Y')) ?></dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-400 dark:text-slate-500">Verkaufspreis</dt>
                        <dd class="font-mono text-slate-800 dark:text-slate-200"><?= e(number_format((float) $sale->salePrice, 2, ',', '.')) ?> €</dd>
                    </div>
                    <?php if ($sale->shippingAmount !== null): ?>
                        <div>
                            <dt class="text-xs text-slate-400 dark:text-slate-500">Versandkosten</dt>
                            <dd class="font-mono text-slate-800 dark:text-slate-200"><?= e(number_format((float) $sale->shippingAmount, 2, ',', '.')) ?> €</dd>
                        </div>
                    <?php endif; ?>
                    <div>
                        <dt class="text-xs text-slate-400 dark:text-slate-500">Kunde</dt>
                        <dd class="text-slate-800 dark:text-slate-200">
                            <?= $saleCustomer !== null ? e($saleCustomer->displayName()) : 'Barverkauf (kein Kunde hinterlegt)' ?>
                        </dd>
                    </div>
                </dl>
                <a href="/rechnungen/<?= e($sale->invoiceId) ?>" class="mt-3 inline-block text-xs font-medium text-brand-700 hover:underline dark:text-brand-400">Zugehörige Rechnung ansehen</a>
                <p class="mt-3 text-xs text-slate-400 dark:text-slate-500">
                    Diese Inventarnummer wurde verkauft und steht daher nicht mehr für die Vermietung zur Verfügung. Sie bleibt dauerhaft erhalten und wird nie wieder neu vergeben.
                </p>
            <?php else: ?>
                <form method="post" action="/inventurnummern/<?= e($inv->id) ?>/verkaufen" class="space-y-3" data-confirm-key="inventory_numbers.sell" data-confirm="Dieses Exemplar unwiderruflich aus dem Bestand verkaufen?" data-confirm-style="danger">
                    <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">
                    <div>
                        <label for="sale_customer_id" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Kunde (optional)</label>
                        <select id="sale_customer_id" name="customer_id"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
                            <option value="">— Barverkauf, kein Kunde —</option>
                            <?php foreach ($customers as $customer): ?>
                                <option value="<?= e($customer->id) ?>"><?= e($customer->displayName()) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($saleErrors['customerId'])): ?>
                            <p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($saleErrors['customerId']) ?></p>
                        <?php endif; ?>
                    </div>
                    <div>
                        <label for="sale_price" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Verkaufspreis (€, netto)</label>
                        <input type="text" id="sale_price" name="sale_price" required placeholder="z. B. 120,00"
                               class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
                        <?php if (isset($saleErrors['salePrice'])): ?>
                            <p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($saleErrors['salePrice']) ?></p>
                        <?php endif; ?>
                    </div>
                    <div>
                        <label for="shipping_amount" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Versandkosten (€, optional)</label>
                        <input type="text" id="shipping_amount" name="shipping_amount" placeholder="leer lassen, falls kein Versand"
                               class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
                        <?php if (isset($saleErrors['shippingAmount'])): ?>
                            <p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($saleErrors['shippingAmount']) ?></p>
                        <?php endif; ?>
                    </div>
                    <div>
                        <label for="sale_note" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Notiz (optional)</label>
                        <input type="text" id="sale_note" name="note" maxlength="500"
                               class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
                    </div>
                    <button type="submit" class="w-full rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">
                        Verkaufen
                    </button>
                    <p class="text-[11px] text-slate-400 dark:text-slate-500">
                        Legt automatisch eine Rechnung (Entwurf) mit diesem Verkaufspreis an. Die Inventarnummer steht danach nicht mehr für die Vermietung zur Verfügung und wird nie wieder neu vergeben.
                    </p>
                </form>
            <?php endif; ?>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-300">Hinweis</h2>
            <p class="text-slate-500 dark:text-slate-400">
                Anschaffungsdatum, Lieferant, abweichender Einkaufspreis, Zeitwert und Lagerort lassen
                sich auf der <a href="/artikel/<?= e($article->id) ?>?edit_inventory=<?= e($inv->id) ?>" class="underline">Artikel-Detailseite</a> bearbeiten.
            </p>
        </div>
    </div>
</div>
