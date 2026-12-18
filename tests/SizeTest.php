<?php

declare(strict_types=1);

namespace Solo\Image\Tests;

use PHPUnit\Framework\TestCase;
use Solo\Image\Internal\Size;

final class SizeTest extends TestCase
{
    public function testBothBoundsAreRespectedWithoutUpscaling(): void
    {
        $size = new Size(120, 80);
        self::assertEquals(new Size(60, 40), $size->fit(100, 40));
        self::assertEquals($size, $size->fit(500, 500));
        self::assertEquals($size, $size->fit(120, null));
    }

    public function testUpscalingFillsTheConstrainingBound(): void
    {
        self::assertEquals(new Size(300, 200), (new Size(120, 80))->fit(300, 300, true));
        self::assertEquals(new Size(20, 30), (new Size(80, 120))->fit(30, 30, true));
        self::assertEquals(new Size(100, 33), (new Size(3, 1))->fit(100, 100, true));
    }

    public function testTheConstrainingWidthIsExactDespiteFloatingPointRounding(): void
    {
        self::assertEquals(new Size(58, 29), (new Size(100, 50))->fit(58, null));
    }

    public function testAHeightBoundAloneFitsPortraitImages(): void
    {
        self::assertEquals(new Size(40, 60), (new Size(80, 120))->fit(null, 60));
    }

    public function testVeryThinImagesKeepAtLeastOnePixel(): void
    {
        self::assertEquals(new Size(1, 1), (new Size(100, 1))->fit(1, null));
    }

    public function testWidthBoundsAreValidatedBeforeReturningAnySizes(): void
    {
        $sizes = (new Size(120, 80))->forWidths([120, '60']);

        $this->expectException(\InvalidArgumentException::class);
        $sizes->rewind();
    }
}
