<?php

declare(strict_types=1);

namespace Solo\Image\Internal;

use Solo\Image\Exception\ImageException;

/** @internal Pixel dimensions of an image or canvas, in display orientation. */
final readonly class Size
{
    /** @var positive-int */
    public int $width;

    /** @var positive-int */
    public int $height;

    public function __construct(int $width, int $height)
    {
        if ($width < 1 || $height < 1) {
            throw new \InvalidArgumentException('Image dimensions must be positive');
        }
        // GD uses signed 32-bit integers. Reject impossible areas before doing any fitting arithmetic.
        if ($width > intdiv(0x7FFFFFFF, $height)) {
            throw new ImageException('Canvas is too large for GD');
        }

        $this->width = $width;
        $this->height = $height;
    }

    /** The constraining side takes its bound exactly. Round the other down, keeping at least one pixel. */
    public function fit(?int $width, ?int $height, bool $upscale = false): self
    {
        if ($width === null && $height === null) {
            throw new \InvalidArgumentException('At least one resize bound is required');
        }
        if (($width !== null && $width < 1) || ($height !== null && $height < 1)) {
            throw new \InvalidArgumentException('Resize bounds must be positive');
        }

        $width ??= $this->width;
        $height ??= $this->height;
        if (!$upscale) {
            $width = min($width, $this->width);
            $height = min($height, $this->height);
        }
        if ($width * $this->height <= $height * $this->width) {
            return new self($width, max(1, intdiv($this->height * $width, $this->width)));
        }

        return new self(max(1, intdiv($this->width * $height, $this->height)), $height);
    }

    /**
     * @param array<array-key, mixed> $widths
     * @return \Generator<positive-int, self> One size per distinct bound, largest first.
     */
    public function forWidths(array $widths): \Generator
    {
        $unique = [];
        foreach ($widths as $width) {
            if (!is_int($width) || $width < 1) {
                throw new \InvalidArgumentException('Widths must be positive integers');
            }
            $unique[$width] = $width;
        }
        rsort($unique, SORT_NUMERIC);

        foreach ($unique as $width) {
            yield $width => $this->fit($width, null);
        }
    }
}
