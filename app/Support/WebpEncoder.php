<?php

namespace App\Support;

use GdImage;
use InvalidArgumentException;

/**
 * Turns any image GD can read into a compact WebP: at most MAX_SIDE pixels on
 * its longest side and at most MAX_BYTES. When the first result is too big,
 * the quality steps down, then the size, until it fits. The declared size is
 * read from the header first: anything over the pixel cap is refused before
 * GD decodes it (a small file can declare a huge canvas).
 */
class WebpEncoder
{
    public const MAX_SIDE = 1920;

    public const MAX_BYTES = 1024 * 1024;

    private const QUALITIES = [80, 65, 50, 35];

    /**
     * @return array{data: string, width: int, height: int, size: int}
     *
     * @throws InvalidArgumentException when the bytes are not a readable image
     * @throws ImageTooLarge when the declared size is over $maxMegapixels
     */
    public static function encode(string $bytes, int $maxMegapixels): array
    {
        $size = @getimagesizefromstring($bytes);
        if ($size === false) {
            throw new InvalidArgumentException('Not a readable image.');
        }
        if ($maxMegapixels * 1_000_000 < $size[0] * $size[1]) {
            throw new ImageTooLarge($maxMegapixels);
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new InvalidArgumentException('Not a readable image.');
        }
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        $image = self::fit($image, self::MAX_SIDE);

        while (true) {
            foreach (self::QUALITIES as $quality) {
                $data = self::webp($image, $quality);
                if (strlen($data) <= self::MAX_BYTES) {
                    return ['data' => $data, 'width' => imagesx($image), 'height' => imagesy($image), 'size' => strlen($data)];
                }
            }
            $image = self::fit($image, (int) floor(max(imagesx($image), imagesy($image)) * 0.75));
        }
    }

    /** Scale down (never up) so the longest side is at most $side. */
    private static function fit(GdImage $image, int $side): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        if (max($width, $height) > $side) {
            $scale = $side / max($width, $height);
            $scaled = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), IMG_BICUBIC);
            if ($scaled === false) {
                throw new InvalidArgumentException('Not a readable image.');
            }
            $image = $scaled;
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    private static function webp(GdImage $image, int $quality): string
    {
        ob_start();
        imagewebp($image, null, $quality);

        return ob_get_clean();
    }
}
