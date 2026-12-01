<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Image;

use App\Application\Image\ImageOptimizationResult;
use App\Application\Image\ImageOptimizerInterface;
use App\Application\Image\UploadedImageOptimizer;
use App\Domain\Image\ImageCompressionLevel;
use App\Domain\Image\ImageOptimizationSettings;
use App\Domain\Image\ImageOptimizationSettingsRepositoryInterface;
use App\Infrastructure\FileStorage\LocalFileStorage;
use Codeception\Test\Unit;
use RuntimeException;

final class UploadedImageOptimizerTest extends Unit
{
    private const STORED = ['storedFilename' => 'img.jpg', 'mimeType' => 'image/jpeg', 'sizeBytes' => 1000, 'originalFilename' => 'foto.jpg'];

    public function testDoesNothingWhenSwitchedOff(): void
    {
        $optimizer = $this->createMock(ImageOptimizerInterface::class);
        $optimizer->method('isAvailable')->willReturn(true);
        $optimizer->expects($this->never())->method('optimize');

        $result = $this->service(new ImageOptimizationSettings(false), $optimizer)->optimizeStored(self::STORED, 'articles/a1');

        $this->assertSame(self::STORED, $result);
    }

    public function testOptimizesWithConfiguredLevelAndReturnsNewSize(): void
    {
        $optimizer = $this->createMock(ImageOptimizerInterface::class);
        $optimizer->method('isAvailable')->willReturn(true);
        $optimizer->expects($this->once())->method('optimize')
            ->with('/uploads/articles/a1/img.jpg', ImageCompressionLevel::Low)
            ->willReturn(new ImageOptimizationResult(1000, 400, true));

        $result = $this->service(new ImageOptimizationSettings(true, ImageCompressionLevel::Low), $optimizer)->optimizeStored(self::STORED, 'articles/a1');

        $this->assertSame(400, $result['sizeBytes']);
    }

    public function testFailureKeepsTheUpload(): void
    {
        $optimizer = $this->createMock(ImageOptimizerInterface::class);
        $optimizer->method('isAvailable')->willReturn(true);
        $optimizer->method('optimize')->willThrowException(new RuntimeException('kaputt'));

        $logFile = ini_get('error_log');
        ini_set('error_log', '/dev/null');
        try {
            $result = $this->service(new ImageOptimizationSettings(true), $optimizer)->optimizeStored(self::STORED, 'articles/a1');
        } finally {
            ini_set('error_log', (string) $logFile);
        }

        $this->assertSame(self::STORED, $result);
    }

    private function service(ImageOptimizationSettings $settings, ImageOptimizerInterface $optimizer): UploadedImageOptimizer
    {
        $repository = $this->createMock(ImageOptimizationSettingsRepositoryInterface::class);
        $repository->method('get')->willReturn($settings);

        return new UploadedImageOptimizer($repository, $optimizer, new LocalFileStorage('/uploads'));
    }
}
