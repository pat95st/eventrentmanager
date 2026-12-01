<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Image;

use App\Domain\Image\ImageCompressionLevel;
use App\Infrastructure\Image\ImageMagickImageOptimizer;
use Codeception\Test\Unit;

final class ImageMagickImageOptimizerTest extends Unit
{
    private string $dir;
    private ImageMagickImageOptimizer $optimizer;

    protected function _before(): void
    {
        $this->optimizer = new ImageMagickImageOptimizer();
        if (!$this->optimizer->isAvailable()) {
            $this->markTestSkipped('ImageMagick is not installed.');
        }
        $this->dir = sys_get_temp_dir() . '/image-optimizer-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0775, true);
    }

    protected function _after(): void
    {
        if (isset($this->dir)) {
            exec('rm -rf ' . escapeshellarg($this->dir));
        }
    }

    public function testLargeJpegIsScaledDownAndGetsSmaller(): void
    {
        $path = $this->dir . '/photo.jpg';
        $this->createImage($path, 3000, 2000, 'jpeg', 100);
        $before = filesize($path);

        $result = $this->optimizer->optimize($path, ImageCompressionLevel::High);

        $this->assertNotNull($result);
        $this->assertTrue($result->replaced);
        $this->assertSame($before, $result->originalBytes);
        clearstatcache();
        $this->assertSame($result->optimizedBytes, filesize($path));
        $this->assertLessThan($before, $result->optimizedBytes);
        [$width, $height, $type] = getimagesize($path);
        $this->assertSame(IMAGETYPE_JPEG, $type);
        $this->assertSame(1600, $width);
        $this->assertSame(1067, $height);
        $this->assertSame([], glob($this->dir . '/*.tmp'));
    }

    public function testSmallImageKeepsItsDimensions(): void
    {
        $path = $this->dir . '/small.png';
        $this->createImage($path, 200, 100, 'png');

        $result = $this->optimizer->optimize($path, ImageCompressionLevel::High);

        $this->assertNotNull($result);
        [$width, $height, $type] = getimagesize($path);
        $this->assertSame([200, 100, IMAGETYPE_PNG], [$width, $height, $type]);
    }

    public function testUnsupportedFilesAreLeftUntouched(): void
    {
        $gif = $this->dir . '/anim.gif';
        $this->createImage($gif, 50, 50, 'gif');
        $pdf = $this->dir . '/doc.jpg';
        file_put_contents($pdf, '%PDF-1.4 not an image');

        $this->assertNull($this->optimizer->optimize($gif, ImageCompressionLevel::High));
        $this->assertNull($this->optimizer->optimize($pdf, ImageCompressionLevel::High));
        $this->assertSame('%PDF-1.4 not an image', file_get_contents($pdf));
    }

    private function createImage(string $path, int $width, int $height, string $format, int $quality = 90): void
    {
        $image = imagecreatetruecolor($width, $height);
        // Noise makes the image realistic to compress.
        for ($y = 0; $y < $height; $y += 4) {
            for ($x = 0; $x < $width; $x += 4) {
                imagefilledrectangle($image, $x, $y, $x + 3, $y + 3, imagecolorallocate($image, ($x * 7 + $y) % 256, ($y * 3) % 256, random_int(0, 255)));
            }
        }
        match ($format) {
            'jpeg' => imagejpeg($image, $path, $quality),
            'png' => imagepng($image, $path, 0),
            'gif' => imagegif($image, $path),
        };
        imagedestroy($image);
    }
}
