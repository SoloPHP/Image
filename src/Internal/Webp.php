<?php

declare(strict_types=1);

namespace Solo\Image\Internal;

use Solo\Image\Exception\AnimatedImageException;
use Solo\Image\Exception\InvalidImageException;

/** @internal Reads a WebP container and, on request, extracts its first frame for GD. */
final class Webp
{
    /**
     * @param positive-int $width
     * @param positive-int $height
     * @return array{int, array{bytes: string, x: int, y: int}|null} The EXIF orientation and the first frame
     *                                                               of an animation.
     */
    public static function inspect(string $bytes, int $width, int $height, bool $firstFrame): array
    {
        if (!str_starts_with($bytes, 'RIFF') || substr($bytes, 8, 4) !== 'WEBP') {
            throw new InvalidImageException('Invalid WebP container');
        }
        $size = self::uint32($bytes, 4);
        if ($size < 4 || $size > strlen($bytes) - 8) {
            throw new InvalidImageException('Truncated WebP container');
        }

        $exif = '';
        $animated = false;
        $frame = null;
        foreach (self::chunks($bytes, 12, $size + 8) as [$type, $offset, $length]) {
            if (
                $type === 'ANIM'
                || $type === 'ANMF'
                || ($type === 'VP8X' && $length > 0 && (ord($bytes[$offset]) & 0x02) !== 0)
            ) {
                if (!$firstFrame) {
                    throw new AnimatedImageException('Animated WebP cannot be processed as a static image');
                }
                $animated = true;
            }
            if ($type === 'ANMF' && $frame === null) {
                $frame = self::frame($bytes, $offset, $length, $width, $height);
            }
            if ($type === 'EXIF') {
                $exif = substr($bytes, $offset, $length);
            }
        }
        if ($animated && $frame === null) {
            throw new InvalidImageException('Animated WebP has no frames');
        }

        return [ExifOrientation::read($exif), $frame];
    }

    /**
     * RIFF and ANMF use the same padded chunks. Keep offsets into the input so skipped chunks cost no copies.
     *
     * @return \Generator<int, array{string, int, int}> Type, payload offset and unpadded length.
     */
    private static function chunks(string $bytes, int $offset, int $end): \Generator
    {
        while ($offset < $end) {
            if ($end - $offset < 8) {
                throw new InvalidImageException('Truncated WebP chunk');
            }
            $size = self::uint32($bytes, $offset + 4);
            if ($size > $end - $offset - 8) {
                throw new InvalidImageException('Truncated WebP chunk');
            }
            yield [substr($bytes, $offset, 4), $offset + 8, $size];

            // Some writers omit the padding after the last chunk.
            $offset += 8 + $size + ($size % 2);
        }
    }

    /** @return array{bytes: string, x: int, y: int} */
    private static function frame(string $bytes, int $start, int $size, int $canvasWidth, int $canvasHeight): array
    {
        if ($size < 16) {
            throw new InvalidImageException('Truncated WebP frame');
        }
        $x = self::uint24($bytes, $start) * 2;
        $y = self::uint24($bytes, $start + 3) * 2;
        $width = self::uint24($bytes, $start + 6) + 1;
        $height = self::uint24($bytes, $start + 9) + 1;
        if ($x + $width > $canvasWidth || $y + $height > $canvasHeight) {
            throw new InvalidImageException('WebP frame lies outside the canvas');
        }

        $alpha = null;
        $bitstream = null;
        foreach (self::chunks($bytes, $start + 16, $start + $size) as [$type, $offset, $length]) {
            if ($type === 'ALPH') {
                $alpha ??= [$offset, $length];
            }
            if ($type === 'VP8 ' || $type === 'VP8L') {
                $bitstream ??= [$type, $offset, $length];
            }
        }
        if ($bitstream === null) {
            throw new InvalidImageException('WebP frame has no image data');
        }

        // Check the bitstream itself before adding VP8X, which would hide its dimensions from getimagesize().
        [$type, $offset, $length] = $bitstream;
        $header = substr($bytes, $offset, min(10, $length));
        $info = @getimagesizefromstring(self::riff(self::chunk($type, $header)));
        if ($info === false || $info[0] !== $width || $info[1] !== $height) {
            throw new InvalidImageException('WebP frame size does not match its header');
        }

        $chunks = '';
        if ($type === 'VP8 ' && $alpha !== null) {
            $chunks = self::chunk('VP8X', "\x10\0\0\0" . substr($bytes, $start + 6, 6))
                . self::chunk('ALPH', substr($bytes, $alpha[0], $alpha[1]));
        }
        $chunks .= self::chunk($type, substr($bytes, $offset, $length));

        return ['bytes' => self::riff($chunks), 'x' => $x, 'y' => $y];
    }

    private static function riff(string $chunks): string
    {
        return 'RIFF' . pack('V', strlen($chunks) + 4) . 'WEBP' . $chunks;
    }

    private static function chunk(string $type, string $data): string
    {
        return $type . pack('V', strlen($data)) . $data . (strlen($data) % 2 === 1 ? "\0" : '');
    }

    private static function uint24(string $bytes, int $offset): int
    {
        return ord($bytes[$offset]) | ord($bytes[$offset + 1]) << 8 | ord($bytes[$offset + 2]) << 16;
    }

    private static function uint32(string $bytes, int $offset): int
    {
        $size = unpack('V', $bytes, $offset)[1] ?? null;
        if (!is_int($size) || $size < 0) {
            throw new InvalidImageException('Invalid WebP chunk size');
        }

        return $size;
    }
}
