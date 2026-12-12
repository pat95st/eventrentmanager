<?php
/** @var \App\Application\Damage\Query\DamageListResult $result */
/** @var string $selectedStatus */
/** @var \App\Domain\Damage\DamageLiability|null $selectedLiability */
/** @var string $search */
/** @var bool $canManage */
/** @var int $overdueAccessoryReturns */
$overdueAccessoryReturns ??= 0;

use App\Domain\Damage\DamageLiability;
use App\Domain\Damage\DamageStatus;
use function App\Infrastructure\Http\e;

$inputClass = 'mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700';
$counts = $result->countsByStatus;
$openCount = ($counts['vorlaeufig'] ?? 0) + ($counts['gemeldet'] ?? 0) + ($counts['bewertet'] ?? 0) + ($counts['abgerechnet'] ?? 0);
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Schäden</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">Schäden an Material aus Veranstaltungen und interne Schäden, mit Bewertung und Abrechnung.</p>
    </div>
    <a href="/schaeden/neu" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">+ Schaden melden</a>
</div>

<div class="mb-4 flex flex-wrap gap-2 text-sm">
    <?php
    $chips = ['offen' => 'Offen (' . $openCount . ')'];
    foreach (DamageStatus::cases() as $status) {
        $chips[$status->value] = $status->label() . ' (' . ($counts[$status->value] ?? 0) . ')';
    }
    // Missing accessories (migration 209): provisional damages past the deadline for the late delivery.
    $chips['nachlieferung-ueberfaellig'] = 'Nachlieferung überfällig (' . $overdueAccessoryReturns . ')';
    $chips['alle'] = 'Alle';
    ?>
    <?php foreach ($chips as $value => $label): ?>
        <a href="/schaeden?status=<?= e($value) ?>"
           class="rounded-full px-3 py-1 <?= $selectedStatus === $value ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<?php require __DIR__ . '/../partials/filter_panel_start.php'; ?>
<form method="get" action="/schaeden" id="damages-filter-form" class="grid grid-cols-1 gap-3 sm:grid-cols-4 border-t border-slate-200 p-4 dark:border-slate-800">
    <input type="hidden" name="status" value="<?= e($selectedStatus) ?>">
    <div class="sm:col-span-2">
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Suche</label>
        <input type="text" name="q" value="<?= e($search) ?>" placeholder="Beschreibung, Inventarnummer, Veranstaltung, Kunde" class="<?= $inputClass ?>">
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Haftung</label>
        <select name="haftung" class="<?= $inputClass ?>">
            <option value="">Alle</option>
            <?php foreach (DamageLiability::cases() as $liability): ?>
                <option value="<?= e($liability->value) ?>" <?= $selectedLiability === $liability ? 'selected' : '' ?>><?= e($liability->label()) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php $filterResetUrl = '/schaeden'; require __DIR__ . '/../partials/filter_actions.php'; ?>
</form>
<?php require __DIR__ . '/../partials/filter_panel_end.php'; ?>

<div id="damages-table-container">
    <?php require __DIR__ . '/_table.php'; ?>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        initPaginatedList({
            container: '#damages-table-container',
            form: '#damages-filter-form',
            endpoint: '/schaeden',
        });
    });
</script>
