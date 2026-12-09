<?php
/** @var \App\Application\Deposit\DepositOverview[] $overviews */
/** @var array<string, string|null> $customerNames */
/** @var \App\Application\Deposit\DepositStatus|null $selectedStatus */

use App\Application\Deposit\DepositStatus;
use function App\Infrastructure\Http\e;

$filters = ['' => 'Alle', 'open' => 'Offen', 'partial' => 'Teilweise', 'secured' => 'Hinterlegt', 'to_refund' => 'Zu erstatten', 'settled' => 'Abgeschlossen'];
$totalHeld = array_sum(array_map(static fn ($o) => max(0, $o->securedCents()), $overviews));
?>

<div class="mb-6 flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Kautionen</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">Veranstaltungen der letzten 90 und nächsten 180 Tage mit Kaution sowie alle noch gehaltenen Kautionen. Gehalten: <span class="font-medium tabular-nums"><?= e(\App\Domain\Deposit\Money::format($totalHeld)) ?></span></p>
    </div>
    <nav class="flex flex-wrap gap-1 text-sm">
        <?php foreach ($filters as $value => $label): ?>
            <?php $active = ($selectedStatus?->value ?? '') === $value; ?>
            <a href="/kautionen<?= $value !== '' ? '?status=' . e($value) : '' ?>" class="rounded-md px-3 py-1.5 <?= $active ? 'bg-brand-600 text-white' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800' ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
</div>

<div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <?php if ($overviews === []): ?>
        <p class="p-6 text-sm text-slate-500 dark:text-slate-400">Keine Kautionen gefunden.</p>
    <?php else: ?>
        <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
            <thead class="bg-slate-50 text-left text-xs font-medium uppercase tracking-wide text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
                <tr>
                    <th class="px-4 py-3">Veranstaltung</th>
                    <th class="px-4 py-3">Kunde</th>
                    <th class="px-4 py-3 text-right">Erforderlich</th>
                    <th class="px-4 py-3 text-right">Hinterlegt</th>
                    <th class="px-4 py-3 text-right">Offen</th>
                    <th class="px-4 py-3">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <?php foreach ($overviews as $overview): ?>
                    <?php $status = $overview->status(); ?>
                    <tr>
                        <td class="px-4 py-3">
                            <a href="/veranstaltungen/<?= e($overview->rental->id) ?>/kaution" class="font-medium text-brand-700 hover:underline dark:text-brand-400"><?= e($overview->rental->eventName) ?></a>
                            <span class="block text-xs text-slate-500"><?= e($overview->rental->startDate->format('d.m.Y')) ?> – <?= e($overview->rental->endDate->format('d.m.Y')) ?></span>
                        </td>
                        <td class="px-4 py-3 text-slate-700 dark:text-slate-300"><?= e($customerNames[$overview->rental->customerId] ?? '–') ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums"><?= e($overview->formattedRequired()) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums"><?= e($overview->formattedSecured()) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums"><?= e($overview->formattedOutstanding()) ?></td>
                        <td class="px-4 py-3"><span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium <?= $status->badgeClasses() ?>"><?= e($status->label()) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
