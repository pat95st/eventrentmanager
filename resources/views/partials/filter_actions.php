<?php
/**
 * Shared action row for list filter forms ("Filtern" + "Zurücksetzen").
 *
 * Always rendered as its own row below the filter fields, in both grid
 * (col-span-full) and flex-wrap (basis-full) forms, so every list page
 * looks the same. The reset link has the same height as the button and is
 * vertically centred next to it.
 *
 * Parameters (set before require, cleared afterwards):
 * @var string|null $filterSubmitLabel Button label, defaults to "Filtern"
 * @var string|null $filterResetUrl    Target of the reset link; null hides the link
 * @var string|null $filterResetLabel  Link label, defaults to "Zurücksetzen"
 */
use function App\Infrastructure\Http\e;

$filterSubmitLabel ??= 'Filtern';
$filterResetLabel ??= 'Zurücksetzen';
?>
<div class="col-span-full flex basis-full flex-wrap items-center gap-2">
    <button type="submit" class="rounded-md border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"><?= e($filterSubmitLabel) ?></button>
    <?php if (($filterResetUrl ?? null) !== null): ?>
        <a href="<?= e($filterResetUrl) ?>" class="inline-flex items-center rounded-md border border-transparent px-3 py-2 text-sm text-slate-500 hover:underline dark:text-slate-400"><?= e($filterResetLabel) ?></a>
    <?php endif; ?>
</div>
<?php unset($filterSubmitLabel, $filterResetUrl, $filterResetLabel); ?>
