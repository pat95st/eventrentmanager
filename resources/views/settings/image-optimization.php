<?php
/**
 * @var \App\Domain\Image\ImageOptimizationSettings $settings
 * @var array<string, string> $errors
 * @var bool $optimizerAvailable
 * @var string|null $optimizerDescription
 * @var array{count: int, savedBytes: int} $statistics
 */

use App\Domain\Image\ImageCompressionLevel;

use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\t;

$formatBytes = static function (int $bytes): string {
    if ($bytes >= 1024 * 1024 * 1024) {
        return number_format($bytes / (1024 * 1024 * 1024), 2, ',', '.') . ' GB';
    }
    if ($bytes >= 1024 * 1024) {
        return number_format($bytes / (1024 * 1024), 1, ',', '.') . ' MB';
    }

    return number_format($bytes / 1024, 0, ',', '.') . ' KB';
};
?>

<div class="mb-6">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100"><?= e(t('settings.image_optimization.title')) ?></h1>
    <p class="text-sm text-slate-500 dark:text-slate-400"><?= e(t('settings.image_optimization.subtitle')) ?></p>
</div>

<?php if ($optimizerAvailable): ?>
    <p class="mb-4 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300">
        <?= e(t('settings.image_optimization.available', ['version' => (string) $optimizerDescription])) ?>
    </p>
<?php else: ?>
    <p class="mb-4 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
        <?= e(t('settings.image_optimization.unavailable')) ?>
    </p>
<?php endif; ?>

<form method="post" action="/einstellungen/bildoptimierung" class="space-y-5 rounded-lg border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
    <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">

    <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
        <input type="checkbox" name="optimize_on_upload" value="1" class="mt-0.5" <?= $settings->optimizeOnUpload ? 'checked' : '' ?>>
        <span>
            <span class="font-medium"><?= e(t('settings.image_optimization.field.optimize_on_upload')) ?></span>
            <span class="block text-xs text-slate-500 dark:text-slate-400"><?= e(t('settings.image_optimization.field.optimize_on_upload_hint')) ?></span>
        </span>
    </label>

    <fieldset>
        <legend class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('settings.image_optimization.field.compression_level')) ?></legend>
        <div class="mt-2 space-y-2">
            <?php foreach (ImageCompressionLevel::cases() as $level): ?>
                <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
                    <input type="radio" name="compression_level" value="<?= e($level->value) ?>" class="mt-0.5" <?= $settings->compressionLevel === $level ? 'checked' : '' ?>>
                    <span>
                        <span class="font-medium"><?= e(t('settings.image_optimization.level.' . $level->value)) ?></span>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">
                            <?= e(t('settings.image_optimization.level_details', ['quality' => (string) $level->quality(), 'size' => (string) $level->maxDimension()])) ?>
                            · <?= e(t('settings.image_optimization.level.' . $level->value . '_hint')) ?>
                        </span>
                    </span>
                </label>
            <?php endforeach; ?>
        </div>
        <?php if (isset($errors['compression_level'])): ?>
            <p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['compression_level']) ?></p>
        <?php endif; ?>
    </fieldset>

    <p class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-500 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400">
        <?= e(t('settings.image_optimization.scope_hint')) ?>
    </p>

    <div class="border-t border-slate-100 pt-4 dark:border-slate-800">
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700"><?= e(t('common.save')) ?></button>
    </div>
</form>

<section class="mt-6 space-y-4 rounded-lg border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
    <div>
        <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300"><?= e(t('settings.image_optimization.existing.title')) ?></h2>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
            <?= e(t('settings.image_optimization.existing.hint', ['level' => t('settings.image_optimization.level.' . $settings->compressionLevel->value)])) ?>
        </p>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
            <?= e(t('settings.image_optimization.existing.statistics', ['count' => (string) $statistics['count'], 'saved' => $formatBytes($statistics['savedBytes'])])) ?>
        </p>
    </div>

    <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
        <input type="checkbox" id="include_optimized" value="1" class="mt-0.5">
        <span>
            <?= e(t('settings.image_optimization.existing.include_optimized')) ?>
            <span class="block text-xs text-slate-500 dark:text-slate-400"><?= e(t('settings.image_optimization.existing.include_optimized_hint')) ?></span>
        </span>
    </label>

    <div class="flex flex-wrap items-center gap-3">
        <button type="button" id="optimize_existing" <?= $optimizerAvailable ? '' : 'disabled' ?>
                class="rounded-md border border-brand-600 px-4 py-2 text-sm font-medium text-brand-700 hover:bg-brand-50 disabled:cursor-not-allowed disabled:opacity-50 dark:text-brand-300 dark:hover:bg-slate-800">
            <?= e(t('settings.image_optimization.existing.start')) ?>
        </button>
        <?php // Wrapper toggles visibility: loading-indicator.js injects .loading-spinner { display: inline-block } after Tailwind, which overrides "hidden" on the spinner itself. ?>
        <span id="optimize_spinner" class="hidden" aria-hidden="true"><span class="loading-spinner text-brand-600 dark:text-brand-400"></span></span>
    </div>

    <div id="optimize_progress" class="hidden space-y-2">
        <div class="h-2 w-full overflow-hidden rounded bg-slate-100 dark:bg-slate-800">
            <div id="optimize_bar" class="h-2 bg-brand-600" style="width:0%"></div>
        </div>
        <p id="optimize_status" class="text-sm text-slate-600 dark:text-slate-400" aria-live="polite"></p>
        <ul id="optimize_errors" class="list-disc space-y-1 pl-5 text-xs text-red-600 dark:text-red-400"></ul>
    </div>
</section>

<script>
    // Existing images are optimized in batches: each request processes images
    // for a few seconds and returns where the next batch continues.
    document.addEventListener('DOMContentLoaded', function () {
        var button = document.getElementById('optimize_existing');
        if (!button) { return; }
        var spinner = document.getElementById('optimize_spinner');
        var progress = document.getElementById('optimize_progress');
        var bar = document.getElementById('optimize_bar');
        var status = document.getElementById('optimize_status');
        var errorList = document.getElementById('optimize_errors');
        var includeOptimized = document.getElementById('include_optimized');
        var texts = <?= json_encode([
            'confirm' => t('settings.image_optimization.existing.confirm'),
            'running' => t('settings.image_optimization.existing.running'),
            'done' => t('settings.image_optimization.existing.done'),
            'failed' => t('settings.image_optimization.existing.failed'),
        ], JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        function formatBytes(bytes) {
            if (bytes >= 1024 * 1024) { return (bytes / (1024 * 1024)).toLocaleString('de-DE', { maximumFractionDigits: 1 }) + ' MB'; }
            return Math.round(bytes / 1024).toLocaleString('de-DE') + ' KB';
        }

        function fill(template, totals) {
            return template
                .replace('{done}', totals.done).replace('{total}', totals.total)
                .replace('{optimized}', totals.optimized).replace('{skipped}', totals.skipped)
                .replace('{failed}', totals.failed).replace('{saved}', formatBytes(totals.saved));
        }

        button.addEventListener('click', function () {
            if (!window.confirm(texts.confirm)) { return; }
            var totals = { done: 0, total: 0, optimized: 0, skipped: 0, failed: 0, saved: 0 };
            button.disabled = true;
            includeOptimized.disabled = true;
            spinner.classList.remove('hidden');
            progress.classList.remove('hidden');
            errorList.replaceChildren();
            bar.style.width = '0%';
            status.textContent = fill(texts.running, totals);

            function finish(message) {
                status.textContent = message;
                button.disabled = false;
                includeOptimized.disabled = false;
                spinner.classList.add('hidden');
            }

            function next(offset) {
                var body = new FormData();
                body.append('csrf_token', window.CSRF_TOKEN);
                body.append('offset', String(offset));
                body.append('include_optimized', includeOptimized.checked ? '1' : '0');
                fetch('/einstellungen/bildoptimierung/bestehende', { method: 'POST', body: body, headers: { 'Accept': 'application/json' } })
                    .then(function (response) {
                        return response.json().then(function (data) {
                            if (!response.ok) { throw new Error(data.error || ('HTTP ' + response.status)); }
                            return data;
                        });
                    })
                    .then(function (data) {
                        totals.total = data.total;
                        totals.done = data.nextOffset;
                        totals.optimized += data.optimized;
                        totals.skipped += data.skipped;
                        totals.failed += data.failed;
                        totals.saved += data.savedBytes;
                        (data.errors || []).forEach(function (message) {
                            var item = document.createElement('li');
                            item.textContent = message;
                            errorList.appendChild(item);
                        });
                        bar.style.width = (data.total > 0 ? Math.round(100 * data.nextOffset / data.total) : 100) + '%';
                        if (data.done) {
                            finish(fill(texts.done, totals));
                        } else {
                            status.textContent = fill(texts.running, totals);
                            next(data.nextOffset);
                        }
                    })
                    .catch(function (error) {
                        finish(texts.failed + ' ' + error.message);
                    });
            }

            next(0);
        });
    });
</script>
