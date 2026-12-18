<?php

declare(strict_types=1);

namespace Solo\Image\Internal;

use Solo\Image\Exception\AnimatedImageException;
use Solo\Image\Exception\ImageTooLargeException;
use Solo\Image\Exception\InvalidImageException;
use Solo\Image\Exception\UnsupportedFormatException;
use Solo\Image\Format;
use Solo\Image\Limits;

/** @internal */
final readonly class Metadata
{
    /**
     * @param positive-int $width
     * @param positive-int $height
     * @param array{bytes: string, x: int, y: int}|null $frame First WebP frame as a still image and its offset.
     */
    private function __construct(
        public int $width,
        public int $height,
        public Format $format,
        public int $orientation,
        public ?array $frame = null,
    ) {
    }

    /** Check limits before reading EXIF or rebuilding an animated WebP frame. */
    public static function inspect(string $bytes, bool $firstFrame = false, Limits $limits = new Limits()): self
    {
        if (strlen($bytes) > $limits->maxBytes) {
            throw new ImageTooLargeException("Image exceeds the limit of {$limits->maxBytes} bytes");
        }

        $info = @getimagesizefromstring($bytes, $segments);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            throw new InvalidImageException('Cannot read image dimensions');
        }

        $format = Format::tryFrom($info['mime'])
            ?? throw new UnsupportedFormatException('Only JPEG, PNG and WebP are supported');
        [$width, $height] = $info;
        // Dividing keeps the check safe even if multiplying the declared dimensions would overflow.
        if ($width > intdiv($limits->maxPixels, $height)) {
            throw new ImageTooLargeException("Image exceeds the limit of {$limits->maxPixels} pixels");
        }

        if ($format === Format::Webp) {
            return new self($width, $height, $format, ...Webp::inspect($bytes, $width, $height, $firstFrame));
        }

        $app1 = is_array($segments) ? ($segments['APP1'] ?? null) : null;
        $orientation = $format === Format::Png
            ? self::scanPng($bytes, $firstFrame)
            : ExifOrientation::jpeg($bytes, is_string($app1) ? $app1 : null);

        return new self($width, $height, $format, $orientation);
    }

    /** GD reads the default image of an animated PNG and skips the frames. */
    private static function scanPng(string $bytes, bool $firstFrame): int
    {
        $length = strlen($bytes);
        $offset = 8;
        $exif = '';
        while ($offset < $length) {
            if ($length - $offset < 12) {
                throw new InvalidImageException('Truncated PNG chunk');
            }
            $size = unpack('N', $bytes, $offset)[1] ?? null;
            if (!is_int($size) || $size < 0 || $size > $length - $offset - 12) {
                throw new InvalidImageException('Truncated PNG chunk');
            }
            $type = substr($bytes, $offset + 4, 4);
            if (!$firstFrame && ($type === 'acTL' || $type === 'fcTL' || $type === 'fdAT')) {
                throw new AnimatedImageException('Animated PNG cannot be processed as a static image');
            }
            if ($type === 'eXIf') {
                $exif = substr($bytes, $offset + 8, $size);
            }
            if ($type === 'IEND') {
                return ExifOrientation::read($exif);
            }
            $offset += $size + 12;
        }

        throw new InvalidImageException('PNG has no end chunk');
    }
}
