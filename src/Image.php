<?php

declare(strict_types=1);

namespace Solo\Image;

use GdImage;
use Solo\Image\Internal\Decoder;
use Solo\Image\Internal\Encoder;
use Solo\Image\Internal\Raster;
use Solo\Image\Internal\Size;

/** An immutable still image. Its pixels never change, so one decoded source can produce many variants. */
final readonly class Image
{
    private Size $size;

    /**
     * A quarter turn for EXIF orientation is expensive on a full-size photo, so it stays pending in $turn,
     * in degrees, until it can be done on a resized copy. Until then the pixels lie on their side.
     */
    private function __construct(private GdImage $pixels, private int $turn, private bool $opaque)
    {
        $this->size = $turn === 0
            ? new Size(imagesx($pixels), imagesy($pixels))
            : new Size(imagesy($pixels), imagesx($pixels));
    }

    /**
     * Detects the format from bytes, applies EXIF orientation and enforces limits before raster decoding.
     * Animated PNG and WebP are rejected unless $firstFrame asks for their first frame as a still image.
     */
    public static function fromBytes(string $bytes, Limits $limits = new Limits(), bool $firstFrame = false): self
    {
        return new self(...Decoder::decode($bytes, $limits, $firstFrame));
    }

    public function width(): int
    {
        return $this->size->width;
    }

    public function height(): int
    {
        return $this->size->height;
    }

    /**
     * Fits within one or both bounds, preserving aspect ratio and never enlarging the source.
     * An image that already fits is returned as is. $fast trades quality for speed on images decoded from JPEG
     * and is ignored for the others, which can be transparent.
     */
    public function resize(?int $width = null, ?int $height = null, bool $fast = false): self
    {
        return $this->scale($this->size->fit($width, $height), $fast);
    }

    /**
     * Fits the whole picture inside exactly $width × $height, centred on transparent margins.
     * A smaller picture is enlarged unless $upscale is false. JPEG output shows the margins white.
     */
    public function contain(int $width, int $height, bool $upscale = true): self
    {
        $canvas = new Size($width, $height);
        $fit = $this->size->fit($width, $height, $upscale);
        if ($fit == $canvas) {
            return $this->scale($fit);
        }

        // Resample straight onto the canvas unless we need a smaller copy to rotate first.
        $image = $this->turn === 0 ? $this : $this->scale($fit);
        $pixels = Raster::turn($image->pixels, $image->turn);
        $x = intdiv($canvas->width - $fit->width, 2);
        $y = intdiv($canvas->height - $fit->height, 2);

        return new self(Raster::place($pixels, $canvas->width, $canvas->height, $x, $y, $fit), 0, false);
    }

    /**
     * Quality is 0..100 for JPEG and WebP. PNG uses lossless compression at level 6.
     * JPEG composites transparency on white. Re-encoding removes source metadata.
     */
    public function encode(Format $format = Format::Webp, int $quality = 82): EncodedImage
    {
        $pixels = Raster::turn($this->pixels, $this->turn);

        return new EncodedImage(
            Encoder::encode($pixels, $format, $quality, $this->opaque),
            $format,
            imagesx($pixels),
            imagesy($pixels),
        );
    }

    /**
     * Encodes a set of width variants, deriving each from the next larger image. Dimensions are always
     * calculated from this image so rounding does not accumulate. Equal sizes share one encoded result.
     *
     * @param int[] $widths Positive width bounds, in any order.
     * @return array<positive-int, EncodedImage> Keyed by requested width, largest first.
     */
    public function encodeWidths(
        array $widths,
        Format $format = Format::Webp,
        int $quality = 82,
        bool $fast = false,
    ): array {
        $variants = [];
        $image = $this;
        $encoded = null;
        foreach ($this->size->forWidths($widths) as $bound => $size) {
            if ($encoded === null || $encoded->width !== $size->width) {
                $image = $image->scale($size, $fast);
                $encoded = $image->encode($format, $quality);
            }
            $variants[$bound] = $encoded;
        }

        return $variants;
    }

    private function scale(Size $size, bool $fast = false): self
    {
        if ($size == $this->size) {
            return $this;
        }

        // Pixels that lie on their side take the size the other way round.
        $pixels = $this->turn === 0
            ? Raster::resize($this->pixels, $size->width, $size->height, $fast && $this->opaque)
            : Raster::resize($this->pixels, $size->height, $size->width, $fast && $this->opaque);

        return new self(Raster::turn($pixels, $this->turn), 0, $this->opaque);
    }
}
