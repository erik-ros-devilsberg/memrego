<?php

namespace App\Support;

use RuntimeException;

/**
 * An upload whose declared size is over the pixel cap: refused before it is
 * decoded, so a small file cannot unpack into gigabytes of memory.
 */
final class ImageTooLarge extends RuntimeException
{
    public function __construct(public readonly int $maxMegapixels)
    {
        parent::__construct("The image may be at most {$maxMegapixels} megapixels.");
    }
}
