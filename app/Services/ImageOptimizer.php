<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Shrinks uploaded JPEG/PNG images in place (same path, same file name, same format):
 *  - downscales so the longest side is at most $maxSide pixels (never upscales)
 *  - JPEG: re-encoded at quality 82 (progressive), EXIF orientation is applied first
 *  - PNG : lossless re-compression, transparency is preserved
 *
 * The original file is only replaced when the result is meaningfully smaller.
 * Any failure leaves the original file untouched, so an upload never breaks because of this.
 */
class ImageOptimizer
{
    public const PRODUCT_MAX_SIDE = 1200;
    public const PROFILE_MAX_SIDE = 600;

    private const JPEG_QUALITY = 82;
    private const MIN_SAVING_RATIO = 0.9; // replace only if new size <= 90% of the original

    /**
     * @return array{optimized: bool, before: int, after: int, reason: string}
     */
    public function optimize(string $path, int $maxSide): array
    {
        $before = @filesize($path) ?: 0;
        $result = ['optimized' => false, 'before' => $before, 'after' => $before, 'reason' => ''];

        try {
            if (!extension_loaded('gd') || !is_file($path)) {
                return ['reason' => 'gd missing or file not found'] + $result;
            }

            $info = @getimagesize($path);
            if ($info === false) {
                return ['reason' => 'not an image'] + $result;
            }

            [$width, $height, $type] = $info;
            if (!in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
                return ['reason' => 'unsupported type (GIF etc. are kept as-is)'] + $result;
            }

            $image = $type === IMAGETYPE_JPEG ? @imagecreatefromjpeg($path) : @imagecreatefrompng($path);
            if (!$image) {
                return ['reason' => 'could not decode'] + $result;
            }

            if ($type === IMAGETYPE_JPEG) {
                $image = $this->applyExifOrientation($image, $path);
                if ($image === null) {
                    return ['reason' => 'unknown EXIF orientation, kept original'] + $result;
                }
                $width = imagesx($image);
                $height = imagesy($image);
            }

            // Downscale if needed
            $scale = min(1, $maxSide / max($width, $height));
            if ($scale < 1) {
                $newW = max(1, (int) round($width * $scale));
                $newH = max(1, (int) round($height * $scale));
                $resized = imagecreatetruecolor($newW, $newH);
                if ($type === IMAGETYPE_PNG) {
                    imagealphablending($resized, false);
                    imagesavealpha($resized, true);
                    imagefill($resized, 0, 0, imagecolorallocatealpha($resized, 0, 0, 0, 127));
                }
                imagecopyresampled($resized, $image, 0, 0, 0, 0, $newW, $newH, $width, $height);
                imagedestroy($image);
                $image = $resized;
            }

            $tmp = $path . '.opt-tmp';
            if ($type === IMAGETYPE_JPEG) {
                imageinterlace($image, true);
                $ok = imagejpeg($image, $tmp, self::JPEG_QUALITY);
            } else {
                imagealphablending($image, false);
                imagesavealpha($image, true);
                $ok = imagepng($image, $tmp, 9);
            }
            imagedestroy($image);

            clearstatcache(true, $tmp);
            $after = $ok ? (int) @filesize($tmp) : 0;

            if (!$ok || $after === 0 || $after > $before * self::MIN_SAVING_RATIO) {
                @unlink($tmp);
                return ['reason' => 'no meaningful saving, kept original'] + $result;
            }

            if (!@rename($tmp, $path)) {
                // Windows: rename over an existing file can fail, fall back to copy
                $copied = @copy($tmp, $path);
                @unlink($tmp);
                if (!$copied) {
                    return ['reason' => 'could not replace file'] + $result;
                }
            }

            return ['optimized' => true, 'before' => $before, 'after' => $after, 'reason' => 'ok'];
        } catch (\Throwable $e) {
            Log::warning('ImageOptimizer failed: ' . $e->getMessage(), ['path' => $path]);
            if (isset($tmp)) {
                @unlink($tmp);
            }
            return ['reason' => 'error: ' . $e->getMessage()] + $result;
        }
    }

    /**
     * Rotates/flips the image according to its EXIF orientation, because the EXIF data is
     * dropped when re-encoding (otherwise phone photos could show up rotated).
     * Returns null when the orientation cannot be determined safely.
     *
     * @param \GdImage $image
     */
    private function applyExifOrientation($image, string $path)
    {
        if (!function_exists('exif_read_data')) {
            return $image; // no EXIF support: most uploads have no orientation tag anyway
        }

        $exif = @exif_read_data($path);
        $orientation = (int) ($exif['Orientation'] ?? 1);

        switch ($orientation) {
            case 1:
                return $image;
            case 2:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                return $image;
            case 3:
                return imagerotate($image, 180, 0);
            case 4:
                imageflip($image, IMG_FLIP_VERTICAL);
                return $image;
            case 5:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                return imagerotate($image, 90, 0);
            case 6:
                return imagerotate($image, -90, 0);
            case 7:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                return imagerotate($image, -90, 0);
            case 8:
                return imagerotate($image, 90, 0);
            default:
                return null;
        }
    }
}
