<?php

declare(strict_types=1);

namespace Solo\Image;

/** The still-image formats supported for reading and encoding. */
enum Format: string
{
    case Jpeg = 'image/jpeg';
    case Png = 'image/png';
    case Webp = 'image/webp';

    public function mimeType(): string
    {
        return $this->value;
    }

    /** Whether this installation of GD has the codec for this format. */
    public function isSupported(): bool
    {
        $codec = match ($this) {
            self::Jpeg => IMG_JPG,
            self::Png => IMG_PNG,
            self::Webp => IMG_WEBP,
        };

        return (imagetypes() & $codec) !== 0;
    }

    public function extension(): string
    {
        return match ($this) {
            self::Jpeg => 'jpg',
            self::Png => 'png',
            self::Webp => 'webp',
        };
    }
}
