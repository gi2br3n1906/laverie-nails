<?php

declare(strict_types=1);

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;

class ProductImageOptimizer
{
    private const MAX_SIDE = 1600;

    // Bound decoded memory for images that are small on disk but very large in pixels.
    private const MAX_SOURCE_PIXELS = 24_000_000;

    private const QUALITY = 82;

    /** @return resource|null The caller closes the returned stream. */
    public function webp(UploadedFile $file, int $maxSide = self::MAX_SIDE, int $quality = self::QUALITY)
    {
        if (! extension_loaded('gd') || ! function_exists('imagewebp') || ! (gd_info()['WebP Support'] ?? false)) {
            return null;
        }

        $path = $file->getPathname();
        $size = @getimagesize($path);

        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::MAX_SOURCE_PIXELS) {
            return null;
        }

        [$width, $height, $type] = $size;
        $decoder = match ($type) {
            IMAGETYPE_JPEG => 'imagecreatefromjpeg',
            IMAGETYPE_PNG => 'imagecreatefrompng',
            IMAGETYPE_WEBP => 'imagecreatefromwebp',
            default => null,
        };

        if ($decoder === null || ! function_exists($decoder) || ! ($image = @$decoder($path))) {
            return null;
        }

        $image = $this->resize($image, $width, $height, $maxSide);

        if ($image === null) {
            return null;
        }

        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $angle = match ($exif['Orientation'] ?? null) {
                3 => 180,
                6 => -90,
                8 => 90,
                default => 0,
            };

            if ($angle !== 0) {
                $image = @imagerotate($image, $angle, 0);

                if ($image === false) {
                    return null;
                }
            }
        }

        $stream = @tmpfile();

        if ($stream === false) {
            return null;
        }

        // GD can report a successful encode even when no usable output was written.
        if (! @imagewebp($image, $stream, $quality) || ! rewind($stream)) {
            fclose($stream);

            return null;
        }

        $header = fread($stream, 12);

        if ($header === false || substr($header, 0, 4) !== 'RIFF' || substr($header, 8, 4) !== 'WEBP' || ! rewind($stream)) {
            fclose($stream);

            return null;
        }

        return $stream;
    }

    private function resize(GdImage $image, int $width, int $height, int $maxSide): ?GdImage
    {
        $longestSide = max($width, $height);

        if ($longestSide <= $maxSide && imageistruecolor($image)) {
            imagesavealpha($image, true);

            return $image;
        }

        $scale = min(1, $maxSide / $longestSide);
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));
        $resized = @imagecreatetruecolor($newWidth, $newHeight);

        if ($resized === false) {
            return null;
        }

        imagealphablending($resized, false);
        imagesavealpha($resized, true);

        return imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height)
            ? $resized
            : null;
    }
}
