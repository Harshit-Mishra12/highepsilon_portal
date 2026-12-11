<?php

namespace HighEpsilon\Platform\Documents;

use Illuminate\Validation\ValidationException;

/** Converts a photo/scan of the user's own handwritten signature into a cropped transparent PNG (visual imprint only). */
final class SignatureImage
{
    /** @return array{png:string,width:int,height:int} */
    public static function clean(string $absolutePath, int $threshold = 170): array
    {
        $data = @file_get_contents($absolutePath);
        $source = $data !== false ? @imagecreatefromstring($data) : false;
        if (! $source) {
            throw ValidationException::withMessages(['signature' => 'The image could not be read. Use a PNG or JPEG photo.']);
        }
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, 1200 / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));
        $image = imagecreatetruecolor($w, $h);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagecopyresampled($image, $source, 0, 0, 0, 0, $w, $h, $width, $height);
        imagedestroy($source);
        $transparent = imagecolorallocatealpha($image, 255, 255, 255, 127);
        [$minX, $minY, $maxX, $maxY] = [$w, $h, -1, -1];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgb = imagecolorat($image, $x, $y);
                $luma = (0.299 * (($rgb >> 16) & 0xFF)) + (0.587 * (($rgb >> 8) & 0xFF)) + (0.114 * ($rgb & 0xFF));
                if ($luma >= $threshold) {
                    imagesetpixel($image, $x, $y, $transparent);
                } else {
                    // Ink becomes a consistent dark blue-black with soft edges.
                    $alpha = (int) max(0, min(127, ($luma / $threshold) * 90));
                    imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, 15, 25, 60, $alpha));
                    [$minX, $minY, $maxX, $maxY] = [min($minX, $x), min($minY, $y), max($maxX, $x), max($maxY, $y)];
                }
            }
        }
        $inkArea = $maxX < 0 ? 0 : ($maxX - $minX + 1) * ($maxY - $minY + 1);
        if ($maxX < 0 || $inkArea < 200 || $inkArea > 0.95 * $w * $h) {
            imagedestroy($image);
            throw ValidationException::withMessages(['signature' => 'No clear signature was found. Sign in dark ink on plain white paper, fill the frame and retake the photo.']);
        }
        $pad = 6;
        $box = ['x' => max(0, $minX - $pad), 'y' => max(0, $minY - $pad)];
        $box['width'] = min($w - $box['x'], $maxX - $minX + 1 + 2 * $pad);
        $box['height'] = min($h - $box['y'], $maxY - $minY + 1 + 2 * $pad);
        $cropped = imagecrop($image, $box);
        imagedestroy($image);
        imagesavealpha($cropped, true);
        ob_start();
        imagepng($cropped);
        $png = (string) ob_get_clean();
        $result = ['png' => $png, 'width' => imagesx($cropped), 'height' => imagesy($cropped)];
        imagedestroy($cropped);

        return $result;
    }
}
