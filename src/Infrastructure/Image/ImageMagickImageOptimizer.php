<?php

declare(strict_types=1);

namespace App\Infrastructure\Image;

use App\Application\Image\ImageOptimizationResult;
use App\Application\Image\ImageOptimizerInterface;
use App\Domain\Image\ImageCompressionLevel;
use RuntimeException;

/**
 * Compresses JPEG, PNG and WebP images with the ImageMagick command line
 * tool ("magick" from version 7, otherwise "convert"). The image keeps its
 * format and file name: it is rotated according to its EXIF orientation,
 * metadata (EXIF incl. GPS position, comments) is removed, images larger
 * than the level's maximum edge length are scaled down and the image is
 * re-encoded with the level's quality. The original is only replaced if the
 * result is smaller.
 *
 * GIFs (often animated), animated PNG/WebP and other formats are skipped.
 */
final class ImageMagickImageOptimizer implements ImageOptimizerInterface
{
    /** @var array{binary: string, version: string}|false|null */
    private array|false|null $detected = null;

    /**
     * @param string|null $binary Path to "magick"/"convert"; null = search in PATH
     */
    public function __construct(
        private readonly ?string $binary = null,
        private readonly int $timeoutSeconds = 120,
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->detect() !== false;
    }

    public function description(): ?string
    {
        $detected = $this->detect();

        return $detected === false ? null : $detected['version'];
    }

    public function optimize(string $absolutePath, ImageCompressionLevel $level): ?ImageOptimizationResult
    {
        $detected = $this->detect();
        if ($detected === false) {
            throw new RuntimeException('ImageMagick ist auf dem Server nicht installiert.');
        }
        if (!is_file($absolutePath)) {
            throw new RuntimeException('Bilddatei wurde nicht gefunden.');
        }

        $format = $this->supportedFormat($absolutePath);
        if ($format === null) {
            return null;
        }

        $originalBytes = (int) filesize($absolutePath);
        $tmpPath = $absolutePath . '.opt-' . bin2hex(random_bytes(4)) . '.tmp';

        try {
            $this->run($detected['binary'], $this->arguments($absolutePath, $tmpPath, $format, $level));

            clearstatcache(true, $tmpPath);
            $optimizedBytes = is_file($tmpPath) ? (int) filesize($tmpPath) : 0;
            if ($optimizedBytes === 0 || @getimagesize($tmpPath) === false) {
                throw new RuntimeException('ImageMagick hat kein gültiges Bild erzeugt.');
            }

            if ($optimizedBytes >= $originalBytes) {
                return new ImageOptimizationResult($originalBytes, $optimizedBytes, replaced: false);
            }

            $permissions = fileperms($absolutePath);
            if (!rename($tmpPath, $absolutePath)) {
                throw new RuntimeException('Optimiertes Bild konnte nicht gespeichert werden.');
            }
            if ($permissions !== false) {
                @chmod($absolutePath, $permissions & 0777);
            }

            return new ImageOptimizationResult($originalBytes, $optimizedBytes, replaced: true);
        } finally {
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    /**
     * Format by file content (never by extension): "jpeg", "png" or "webp",
     * null for anything else and for animations.
     */
    private function supportedFormat(string $path): ?string
    {
        $info = @getimagesize($path);
        if ($info === false) {
            return null;
        }

        $format = match ($info[2]) {
            IMAGETYPE_JPEG => 'jpeg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };
        if ($format === 'png' || $format === 'webp') {
            // Animated PNG (acTL chunk) / animated WebP (ANIM chunk): keep as is.
            $head = (string) file_get_contents($path, false, null, 0, 4096);
            if (str_contains($head, $format === 'png' ? 'acTL' : 'ANIM')) {
                return null;
            }
        }

        return $format;
    }

    /** @return list<string> */
    private function arguments(string $source, string $target, string $format, ImageCompressionLevel $level): array
    {
        $size = $level->maxDimension();
        $args = [
            '-limit', 'memory', '256MiB',
            '-limit', 'map', '512MiB',
            // Explicit coder: never let ImageMagick guess the type from the content.
            $format . ':' . $source,
            '-auto-orient',
            '-strip',
            '-resize', $size . 'x' . $size . '>',
        ];

        switch ($format) {
            case 'jpeg':
                array_push($args, '-colorspace', 'sRGB', '-sampling-factor', '4:2:0', '-interlace', 'JPEG', '-quality', (string) $level->quality());
                break;
            case 'webp':
                array_push($args, '-quality', (string) $level->quality(), '-define', 'webp:method=6');
                break;
            case 'png':
                // Maximum zlib compression with adaptive filtering; 16-bit
                // channels (no visible difference on screen) become 8-bit.
                array_push($args, '-depth', '8', '-define', 'png:compression-level=9', '-define', 'png:compression-filter=5', '-define', 'png:compression-strategy=1');
                break;
        }

        $args[] = $format . ':' . $target;

        return $args;
    }

    /** @param list<string> $args */
    private function run(string $binary, array $args): void
    {
        $command = escapeshellarg($binary) . ' ' . implode(' ', array_map('escapeshellarg', $args));
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('ImageMagick konnte nicht gestartet werden.');
        }

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stderr = '';
        $deadline = microtime(true) + $this->timeoutSeconds;
        while (true) {
            $stderr .= (string) stream_get_contents($pipes[2]);
            stream_get_contents($pipes[1]);
            $status = proc_get_status($process);
            if (!$status['running']) {
                break;
            }
            if (microtime(true) > $deadline) {
                proc_terminate($process, 9);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($process);
                throw new RuntimeException('ImageMagick hat zu lange gebraucht (Zeitlimit ' . $this->timeoutSeconds . ' s).');
            }
            usleep(20000);
        }
        $stderr .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $exitCode = $status['exitcode'];
        if ($exitCode !== 0) {
            $message = trim($stderr);
            throw new RuntimeException('ImageMagick ist fehlgeschlagen' . ($message !== '' ? ': ' . mb_substr($message, 0, 300) : ' (Exit-Code ' . $exitCode . ').'));
        }
    }

    /** @return array{binary: string, version: string}|false */
    private function detect(): array|false
    {
        if ($this->detected !== null) {
            return $this->detected;
        }
        $this->detected = false;

        if (!function_exists('proc_open') || !function_exists('exec')) {
            return false;
        }

        $candidates = $this->binary !== null && $this->binary !== '' ? [$this->binary] : ['magick', 'convert'];
        foreach ($candidates as $candidate) {
            $output = [];
            $exitCode = 1;
            @exec(escapeshellarg($candidate) . ' -version 2>/dev/null', $output, $exitCode);
            $firstLine = $output[0] ?? '';
            if ($exitCode === 0 && str_contains($firstLine, 'ImageMagick')) {
                $version = preg_match('/ImageMagick\s+(\S+)/', $firstLine, $m) === 1 ? 'ImageMagick ' . $m[1] : 'ImageMagick';
                $this->detected = ['binary' => $candidate, 'version' => $version];
                break;
            }
        }

        return $this->detected;
    }
}
