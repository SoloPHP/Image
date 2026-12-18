<?php

declare(strict_types=1);

namespace Solo\Image\Tests;

use GdImage;
use PHPUnit\Framework\TestCase;
use Solo\Image\Format;
use Solo\Image\Image;

final class EncodeWidthsTest extends TestCase
{
    public function testEverySizeUsesTheOriginalAspectRatio(): void
    {
        $source = Image::fromBytes(Fixtures::encode(Fixtures::canvas(1500, 1000), Format::Jpeg));
        $variants = $source->encodeWidths([150, 300, 400, 800, 1400]);

        // A chain of resize() calls would round 400 x 266 down to 300 x 199 and 150 x 99.
        self::assertSame([1400, 800, 400, 300, 150], array_keys($variants));
        self::assertSame([933, 533, 266, 200, 100], array_column($variants, 'height'));
        foreach ($variants as $width => $variant) {
            self::assertSame($width, $variant->width);
            self::assertSame(Format::Webp, $variant->format);
            $info = getimagesizefromstring($variant->bytes);
            self::assertIsArray($info);
            self::assertSame([$width, $variant->height], [$info[0], $info[1]]);
        }
        self::assertSame([1500, 1000], [$source->width(), $source->height()]);
    }

    public function testLargerBoundsReuseOneEncodingAndRepeatedKeysCollapse(): void
    {
        $source = Image::fromBytes(Fixtures::encode(Fixtures::canvas(180, 120), Format::Jpeg));
        $variants = $source->encodeWidths([150, 300, 180, 150, 400], Format::Jpeg, 75, fast: true);

        self::assertSame([400, 300, 180, 150], array_keys($variants));
        self::assertSame($variants[400], $variants[300]);
        self::assertSame($variants[400], $variants[180]);
        self::assertSame(180, $variants[400]->width);
        self::assertSame($source->resize(150, fast: true)->encode(Format::Jpeg, 75)->bytes, $variants[150]->bytes);
        self::assertSame([], $source->encodeWidths([]));
    }

    public function testRotatedTransparentSourceUsesDisplayWidths(): void
    {
        $canvas = Fixtures::transparent(80, 40);
        imagefilledrectangle($canvas, 0, 0, 79, 19, 0xFF0000);
        $png = Fixtures::encode($canvas, Format::Png);
        $source = Image::fromBytes(Fixtures::afterIhdr($png, Fixtures::pngChunk('eXIf', Fixtures::tiff(6))));
        $variants = $source->encodeWidths([10, 20, 80], Format::Png);

        foreach ($variants as $bound => $variant) {
            $width = min($bound, 40);
            self::assertSame([$width, 2 * $width], [$variant->width, $variant->height]);
            $pixels = imagecreatefromstring($variant->bytes);
            self::assertInstanceOf(GdImage::class, $pixels);
            self::assertSame(0x7F000000, imagecolorat($pixels, 0, 0));
            self::assertSame(0xFF0000, imagecolorat($pixels, $width - 1, 0));
        }
    }

    public function testRejectsInvalidWidths(): void
    {
        $source = Image::fromBytes(Fixtures::encode(Fixtures::canvas(2, 2), Format::Png));

        $this->expectException(\InvalidArgumentException::class);
        $source->encodeWidths([2, 0]);
    }
}
