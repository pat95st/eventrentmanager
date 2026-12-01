<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Command\CommandBus;
use App\Application\Image\Command\OptimizeStoredImages;
use App\Application\Image\Command\OptimizeStoredImagesResult;
use App\Application\Image\Command\UpdateImageOptimizationSettings;
use App\Application\Image\ImageOptimizerInterface;
use App\Application\Image\Query\GetImageOptimizationSettings;
use App\Application\Query\QueryBus;
use App\Domain\Exception\ValidationException;
use App\Domain\Image\ImageOptimizationSettings;
use App\Domain\Image\OptimizedImageRegistryInterface;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;
use function App\Infrastructure\Http\t;

/**
 * Settings › Bildoptimierung: automatic optimization of uploaded images,
 * compression level and optimization of existing images (in batches via
 * fetch(), see resources/views/settings/image-optimization.php).
 */
final class ImageOptimizationSettingsController
{
    /** Seconds per batch request, well below common PHP/proxy timeouts. */
    private const BATCH_TIME_BUDGET = 15.0;

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly ImageOptimizerInterface $optimizer,
        private readonly OptimizedImageRegistryInterface $registry,
    ) {
    }

    public function edit(Request $request): void
    {
        $this->render($this->currentSettings());
    }

    public function update(Request $request): void
    {
        try {
            $this->commands->dispatch(new UpdateImageOptimizationSettings(
                optimizeOnUpload: $request->input('optimize_on_upload') === '1',
                compressionLevel: $request->input('compression_level'),
            ));
        } catch (ValidationException $e) {
            $this->render($this->currentSettings(), $e->errors());

            return;
        }

        Flash::success(t('settings.image_optimization.flash.saved'));
        Response::redirect('/einstellungen/bildoptimierung');
    }

    /** JSON endpoint: optimizes the next batch of existing images. */
    public function optimizeExisting(Request $request): void
    {
        @set_time_limit(120);

        try {
            $result = $this->commands->dispatch(new OptimizeStoredImages(
                offset: max(0, (int) $request->input('offset', '0')),
                includeAlreadyOptimized: $request->input('include_optimized') === '1',
                timeBudgetSeconds: self::BATCH_TIME_BUDGET,
            ));
        } catch (ValidationException $e) {
            Response::json(['error' => implode(' ', $e->errors())], 422);

            return;
        }
        assert($result instanceof OptimizeStoredImagesResult);

        Response::json($result->toArray());
    }

    private function currentSettings(): ImageOptimizationSettings
    {
        $settings = $this->queries->ask(new GetImageOptimizationSettings());
        assert($settings instanceof ImageOptimizationSettings);

        return $settings;
    }

    /** @param array<string, string> $errors */
    private function render(ImageOptimizationSettings $settings, array $errors = []): void
    {
        echo View::page('settings/image-optimization', [
            'settings' => $settings,
            'errors' => $errors,
            'optimizerAvailable' => $this->optimizer->isAvailable(),
            'optimizerDescription' => $this->optimizer->description(),
            'statistics' => $this->registry->statistics(),
        ], activeNav: 'settings-bildoptimierung', title: t('settings.image_optimization.title'));
    }
}
