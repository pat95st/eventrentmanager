<?php

declare(strict_types=1);

namespace App\Shared;

use InvalidArgumentException;

/**
 * A file whose bytes are already in memory, e.g. a document sent base64
 * encoded through the MCP server. Counterpart to the $_FILES arrays of real
 * HTTP uploads, which can only be stored with move_uploaded_file().
 */
final class InMemoryFile
{
    public function __construct(
        public readonly string $bytes,
        public readonly string $filename,
    ) {
    }

    /**
     * Decodes a base64 string (standard or URL-safe alphabet, optionally as
     * data URI "data:application/pdf;base64,…", whitespace ignored).
     *
     * @throws InvalidArgumentException if the string is not valid base64 or empty
     */
    public static function fromBase64(string $base64, string $filename): self
    {
        $base64 = trim($base64);
        if (str_starts_with($base64, 'data:') && ($comma = strpos($base64, ',')) !== false) {
            $base64 = substr($base64, $comma + 1);
        }
        $base64 = strtr((string) preg_replace('/\s+/', '', $base64), '-_', '+/');
        $bytes = base64_decode($base64, true);
        if ($bytes === false || $bytes === '') {
            throw new InvalidArgumentException('The file content is not valid base64.');
        }

        return new self($bytes, $filename);
    }

    public function size(): int
    {
        return strlen($this->bytes);
    }

    /** MIME type detected from the content (not from the file name). */
    public function detectedMimeType(): string
    {
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $type = finfo_buffer($finfo, $this->bytes);
                if (is_string($type) && $type !== '') {
                    return $type;
                }
            }
        }

        return match (true) {
            str_starts_with($this->bytes, '%PDF') => 'application/pdf',
            str_starts_with($this->bytes, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($this->bytes, "\x89PNG\r\n\x1a\n") => 'image/png',
            default => 'application/octet-stream',
        };
    }
}
