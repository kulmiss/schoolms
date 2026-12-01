<?php

declare(strict_types=1);

namespace App\Files;

use GdImage;
use Illuminate\Validation\ValidationException;

/**
 * Reads an uploaded image safely, turns it the right way up (phone cameras),
 * and saves it smaller as WebP. Re-saving also drops hidden data such as GPS places.
 */
final class ImageProcessor
{
    /** A square cut from the middle (for photos), as WebP bytes. */
    public function square(string $path, int $size, string $field = 'file'): string
    {
        $image = $this->open($path, $field);
        $w = imagesx($image);
        $h = imagesy($image);
        $side = min($w, $h);
        $out = min($side, $size);

        $square = $this->canvas($out, $out);
        imagecopyresampled($square, $image, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), $out, $out, $side, $side);

        return $this->webp($square);
    }

    /** The whole image, made smaller when one side is longer than $max, as WebP bytes. */
    public function fit(string $path, int $max, string $field = 'file'): string
    {
        $image = $this->open($path, $field);
        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min(1, $max / max($w, $h));

        if ($scale >= 1) {
            return $this->webp($image);
        }

        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $small = $this->canvas($nw, $nh);
        imagecopyresampled($small, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $this->webp($small);
    }

    private function open(string $path, string $field): GdImage
    {
        $info = @getimagesize($path);

        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            throw ValidationException::withMessages([$field => __('This image cannot be read. Try a JPG, PNG or WebP picture.')]);
        }

        if ((int) config('schoolms.files.max_pixels') < $info[0] * $info[1]) {
            throw ValidationException::withMessages([$field => __('This image is too large. Use a smaller picture.')]);
        }

        $bytes = file_get_contents($path);
        $image = $bytes === false ? false : @imagecreatefromstring($bytes);

        if ($image === false) {
            throw ValidationException::withMessages([$field => __('This image cannot be read. Try a JPG, PNG or WebP picture.')]);
        }

        imagepalettetotruecolor($image);

        return $info[2] === IMAGETYPE_JPEG ? $this->upright($image, $path) : $image;
    }

    /** Phone photos store "which way is up" separately (EXIF orientation 1–8). */
    private function upright(GdImage $image, string $path): GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $turned = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            5, 6 => imagerotate($image, 270, 0),
            7, 8 => imagerotate($image, 90, 0),
            default => $image,
        };

        if ($turned === false) {
            return $image;
        }

        // 2, 4, 5 and 7 are also mirrored.
        match ($orientation) {
            2, 5, 7 => imageflip($turned, IMG_FLIP_HORIZONTAL),
            4 => imageflip($turned, IMG_FLIP_VERTICAL),
            default => null,
        };

        return $turned;
    }

    private function canvas(int $w, int $h): GdImage
    {
        $canvas = imagecreatetruecolor(max(1, $w), max(1, $h));
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);

        return $canvas;
    }

    private function webp(GdImage $image): string
    {
        imagesavealpha($image, true);
        ob_start();
        imagewebp($image, null, 82);

        return (string) ob_get_clean();
    }
}
