<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Shared\InMemoryFile;
use Codeception\Test\Unit;
use InvalidArgumentException;

final class InMemoryFileTest extends Unit
{
    public function testDecodesStandardUrlSafeAndDataUriBase64(): void
    {
        $bytes = "%PDF-1.4\n\xFB\xFF\xFE";
        $standard = base64_encode($bytes);

        $this->assertSame($bytes, InMemoryFile::fromBase64($standard, 'a.pdf')->bytes);
        $this->assertSame($bytes, InMemoryFile::fromBase64(chunk_split($standard, 4, "\n"), 'a.pdf')->bytes, 'line breaks are ignored');
        $this->assertSame($bytes, InMemoryFile::fromBase64(strtr($standard, '+/', '-_'), 'a.pdf')->bytes, 'URL-safe alphabet');
        $this->assertSame($bytes, InMemoryFile::fromBase64('data:application/pdf;base64,' . $standard, 'a.pdf')->bytes);
        $this->assertSame(strlen($bytes), InMemoryFile::fromBase64($standard, 'a.pdf')->size());
    }

    public function testRejectsInvalidOrEmptyBase64(): void
    {
        foreach (['', 'not base64!', '   '] as $input) {
            try {
                InMemoryFile::fromBase64($input, 'a.pdf');
                $this->fail('"' . $input . '" must be rejected.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testDetectsTheTypeFromTheContent(): void
    {
        $this->assertSame('application/pdf', (new InMemoryFile("%PDF-1.4\n%%EOF\n", 'x.png'))->detectedMimeType());
        $this->assertSame('image/png', (new InMemoryFile(self::png(), 'x.pdf'))->detectedMimeType());
        $this->assertNotContains((new InMemoryFile('hello world', 'x.pdf'))->detectedMimeType(), ['application/pdf', 'image/png', 'image/jpeg']);
    }

    public static function png(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==', true);
    }
}
