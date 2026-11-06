<?php

namespace Tests\Unit;

use App\Support\WebpEncoder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * The encoder behind request images: any GD-readable image comes out as WebP,
 * at most 1920px on its longest side and at most 1 MB.
 */
class WebpEncoderTest extends TestCase
{
    private function png(int $width, int $height, bool $noise = false): string
    {
        $image = imagecreatetruecolor($width, $height);
        if ($noise) {
            // Random pixels barely compress, which forces the size step-down.
            for ($y = 0; $y < $height; $y++) {
                for ($x = 0; $x < $width; $x++) {
                    imagesetpixel($image, $x, $y, mt_rand(0, 0xFFFFFF));
                }
            }
        } else {
            imagefill($image, 0, 0, 0x336699);
        }
        ob_start();
        imagepng($image, null, 1);

        return ob_get_clean();
    }

    public function test_it_converts_to_webp_and_keeps_a_small_image_as_it_is(): void
    {
        $result = WebpEncoder::encode($this->png(400, 300));

        $this->assertSame('image/webp', (new \finfo(FILEINFO_MIME_TYPE))->buffer($result['data']));
        $this->assertSame([400, 300], [$result['width'], $result['height']]);
    }

    public function test_it_scales_the_longest_side_down_to_1920(): void
    {
        $result = WebpEncoder::encode($this->png(3000, 1500));

        $this->assertSame([1920, 960], [$result['width'], $result['height']]);

        $tall = WebpEncoder::encode($this->png(1000, 4000));
        $this->assertSame([480, 1920], [$tall['width'], $tall['height']]);
    }

    public function test_it_steps_down_until_the_result_is_at_most_1_mb(): void
    {
        $result = WebpEncoder::encode($this->png(1900, 1900, noise: true));

        $this->assertLessThanOrEqual(WebpEncoder::MAX_BYTES, strlen($result['data']));
        $this->assertSame(strlen($result['data']), $result['size']);
    }

    public function test_it_refuses_what_is_not_an_image(): void
    {
        $this->expectException(InvalidArgumentException::class);

        WebpEncoder::encode('not an image');
    }

    public function test_empty_bytes_are_refused_as_unreadable(): void
    {
        $this->expectException(InvalidArgumentException::class);

        WebpEncoder::encode('');
    }
}
