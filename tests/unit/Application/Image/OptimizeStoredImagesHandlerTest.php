<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Image;

use App\Application\Image\Command\OptimizeStoredImages;
use App\Application\Image\Command\OptimizeStoredImagesHandler;
use App\Application\Image\ImageOptimizationResult;
use App\Application\Image\ImageOptimizerInterface;
use App\Domain\Article\ArticleAdImage;
use App\Domain\Article\ArticleAdImageFormat;
use App\Domain\Article\ArticleAdImageRepositoryInterface;
use App\Domain\Image\ImageCompressionLevel;
use App\Domain\Image\ImageOptimizationSettings;
use App\Domain\Image\ImageOptimizationSettingsRepositoryInterface;
use App\Domain\Image\OptimizedImageRegistryInterface;
use App\Domain\Image\StoredImage;
use App\Domain\Image\StoredImageCatalogInterface;
use App\Infrastructure\FileStorage\LocalFileStorage;
use Codeception\Test\Unit;
use DateTimeImmutable;
use RuntimeException;

final class OptimizeStoredImagesHandlerTest extends Unit
{
    private string $dir;

    protected function _before(): void
    {
        $this->dir = sys_get_temp_dir() . '/optimize-stored-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/articles/a1', 0775, true);
        mkdir($this->dir . '/article-ad-images/a1', 0775, true);
        mkdir($this->dir . '/rma-versandfotos/r1', 0775, true);
        file_put_contents($this->dir . '/articles/a1/photo.jpg', str_repeat('x', 1000));
        file_put_contents($this->dir . '/articles/a1/ai-copy.png', 'ai-bytes');
        file_put_contents($this->dir . '/article-ad-images/a1/ad.png', 'ai-bytes');
        file_put_contents($this->dir . '/rma-versandfotos/r1/box.jpg', str_repeat('y', 500));
    }

    protected function _after(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testOptimizesImagesAndSkipsAiCopiesAndAlreadyOptimizedOnes(): void
    {
        $catalog = new InMemoryCatalog([
            new StoredImage(StoredImage::SOURCE_ARTICLE, 'img-1', 'articles/a1', 'photo.jpg', 'a1'),
            new StoredImage(StoredImage::SOURCE_ARTICLE, 'img-ai', 'articles/a1', 'ai-copy.png', 'a1'),
            new StoredImage(StoredImage::SOURCE_RMA_PACKAGE_PHOTO, 'photo-1', 'rma-versandfotos/r1', 'box.jpg'),
            new StoredImage(StoredImage::SOURCE_VENUE, 'missing', 'venues/v1', 'gone.jpg'),
        ]);
        $registry = new InMemoryRegistry(['rma-versandfotos/r1/box.jpg']);
        $optimizer = new HalvingOptimizer();

        $result = $this->handler($catalog, $registry, $optimizer)->handle(new OptimizeStoredImages(timeBudgetSeconds: null));

        $this->assertTrue($result->isDone());
        $this->assertSame(4, $result->total);
        $this->assertSame(1, $result->optimized);
        $this->assertSame(3, $result->skipped);
        $this->assertSame(500, $result->savedBytes);
        $this->assertSame([$this->dir . '/articles/a1/photo.jpg'], $optimizer->optimized);
        $this->assertSame(['img-ai'], $catalog->aiFlagged);
        $this->assertSame(ImageCompressionLevel::High, $registry->marked['articles/a1/photo.jpg']);
        $this->assertSame('ai-bytes', file_get_contents($this->dir . '/articles/a1/ai-copy.png'));
    }

    public function testIncludeAlreadyOptimizedUpdatesStoredSize(): void
    {
        $catalog = new InMemoryCatalog([new StoredImage(StoredImage::SOURCE_RMA_PACKAGE_PHOTO, 'photo-1', 'rma-versandfotos/r1', 'box.jpg')]);
        $registry = new InMemoryRegistry(['rma-versandfotos/r1/box.jpg']);

        $result = $this->handler($catalog, $registry, new HalvingOptimizer())->handle(new OptimizeStoredImages(includeAlreadyOptimized: true, timeBudgetSeconds: null));

        $this->assertSame(1, $result->optimized);
        $this->assertSame(['photo-1' => 250], $catalog->sizes);
    }

    public function testFailuresAreReportedAndTheRunContinues(): void
    {
        $catalog = new InMemoryCatalog([
            new StoredImage(StoredImage::SOURCE_VENUE, 'v', 'articles/a1', 'photo.jpg'),
            new StoredImage(StoredImage::SOURCE_RMA_PACKAGE_PHOTO, 'photo-1', 'rma-versandfotos/r1', 'box.jpg'),
        ]);
        $optimizer = new HalvingOptimizer(failFor: 'photo.jpg');

        $result = $this->handler($catalog, new InMemoryRegistry(), $optimizer)->handle(new OptimizeStoredImages(timeBudgetSeconds: null));

        $this->assertSame(1, $result->failed);
        $this->assertSame(1, $result->optimized);
        $this->assertStringContainsString('articles/a1/photo.jpg', $result->errors[0]);
    }

    public function testBatchStopsAfterTimeBudgetAndContinuesAtOffset(): void
    {
        $catalog = new InMemoryCatalog([
            new StoredImage(StoredImage::SOURCE_VENUE, 'v1', 'articles/a1', 'photo.jpg'),
            new StoredImage(StoredImage::SOURCE_RMA_PACKAGE_PHOTO, 'photo-1', 'rma-versandfotos/r1', 'box.jpg'),
        ]);
        $handler = $this->handler($catalog, new InMemoryRegistry(), new HalvingOptimizer());

        $first = $handler->handle(new OptimizeStoredImages(offset: 0, timeBudgetSeconds: 0.0));
        $this->assertSame(1, $first->nextOffset);
        $this->assertFalse($first->isDone());

        $second = $handler->handle(new OptimizeStoredImages(offset: $first->nextOffset, timeBudgetSeconds: 0.0));
        $this->assertSame(2, $second->nextOffset);
        $this->assertTrue($second->isDone());
    }

    private function handler(InMemoryCatalog $catalog, InMemoryRegistry $registry, HalvingOptimizer $optimizer): OptimizeStoredImagesHandler
    {
        $settings = $this->createMock(ImageOptimizationSettingsRepositoryInterface::class);
        $settings->method('get')->willReturn(new ImageOptimizationSettings(true, ImageCompressionLevel::High));
        $adImages = $this->createMock(ArticleAdImageRepositoryInterface::class);
        $adImages->method('findByArticle')->willReturn([
            new ArticleAdImage('ad-1', 'a1', 'a1/ad.png', ArticleAdImageFormat::cases()[0], 'prompt', null, new DateTimeImmutable()),
        ]);

        return new OptimizeStoredImagesHandler($catalog, $registry, $settings, $optimizer, new LocalFileStorage($this->dir), $adImages);
    }
}

final class InMemoryCatalog implements StoredImageCatalogInterface
{
    /** @var list<string> */
    public array $aiFlagged = [];
    /** @var array<string, int> */
    public array $sizes = [];

    /** @param list<StoredImage> $images */
    public function __construct(private readonly array $images)
    {
    }

    public function all(): array
    {
        return $this->images;
    }

    public function updateSize(StoredImage $image, int $sizeBytes): void
    {
        $this->sizes[$image->id] = $sizeBytes;
    }

    public function markArticleImageAsAiGenerated(string $articleImageId): void
    {
        $this->aiFlagged[] = $articleImageId;
    }
}

final class InMemoryRegistry implements OptimizedImageRegistryInterface
{
    /** @var array<string, ImageCompressionLevel> */
    public array $marked = [];

    /** @param list<string> $optimized */
    public function __construct(private readonly array $optimized = [])
    {
    }

    public function isOptimized(string $filePath): bool
    {
        return in_array($filePath, $this->optimized, true) || isset($this->marked[$filePath]);
    }

    public function markOptimized(string $filePath, ImageCompressionLevel $level, int $originalBytes, int $optimizedBytes): void
    {
        $this->marked[$filePath] = $level;
    }

    public function statistics(): array
    {
        return ['count' => count($this->marked), 'savedBytes' => 0];
    }
}

final class HalvingOptimizer implements ImageOptimizerInterface
{
    /** @var list<string> */
    public array $optimized = [];

    public function __construct(private readonly ?string $failFor = null)
    {
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function description(): ?string
    {
        return 'test';
    }

    public function optimize(string $absolutePath, ImageCompressionLevel $level): ?ImageOptimizationResult
    {
        if ($this->failFor !== null && str_ends_with($absolutePath, $this->failFor)) {
            throw new RuntimeException('kaputt');
        }
        $this->optimized[] = $absolutePath;
        $size = (int) filesize($absolutePath);

        return new ImageOptimizationResult($size, intdiv($size, 2), true);
    }
}
