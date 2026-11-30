<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\ProductImageOptimizer;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProductImageOptimizerTest extends TestCase
{
    #[DataProvider('orientations')]
    public function test_applies_jpeg_exif_orientation(int $orientation, int $width, int $height, int $cornerX, int $cornerY): void
    {
        if (! function_exists('exif_read_data') || ! function_exists('imagewebp') || ! (gd_info()['WebP Support'] ?? false)) {
            $this->markTestSkipped('GD WebP and EXIF support are required.');
        }

        $file = UploadedFile::fake()->image('camera.jpg', 80, 40);
        $jpeg = imagecreatetruecolor(80, 40);
        imagefilledrectangle($jpeg, 0, 0, 39, 19, imagecolorallocate($jpeg, 255, 0, 0));
        imagejpeg($jpeg, $file->getPathname());
        $bytes = file_get_contents($file->getPathname());

        // Insert a minimal EXIF APP1 segment with a single Orientation tag.
        $exif = "Exif\0\0II".pack('vVvvvVvvV', 42, 8, 1, 0x0112, 3, 1, $orientation, 0, 0);
        file_put_contents($file->getPathname(), substr($bytes, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($bytes, 2));
        $this->assertSame($orientation, exif_read_data($file->getPathname())['Orientation']);

        $stream = (new ProductImageOptimizer)->webp($file);
        $this->assertIsResource($stream);

        try {
            $image = imagecreatefromstring(stream_get_contents($stream));
            $this->assertSame([$width, $height], [imagesx($image), imagesy($image)]);
            $this->assertGreaterThan(200, imagecolorsforindex($image, imagecolorat($image, $cornerX, $cornerY))['red']);
        } finally {
            fclose($stream);
        }
    }

    public static function orientations(): array
    {
        return [
            '180 degrees' => [3, 80, 40, 65, 30],
            '90 degrees clockwise' => [6, 40, 80, 30, 15],
            '90 degrees counterclockwise' => [8, 40, 80, 10, 65],
        ];
    }
}
