<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class ImageSanitizerService
{
    /**
     * @var array<string, string>
     */
    private const ALLOWED_MIME_TO_EXTENSION = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    private const MAX_STORED_EDGE = 1800;

    /**
     * Validates magic-byte MIME type, downscales oversized photos, re-encodes via PHP GD
     * to strip all EXIF/GPS metadata, and computes content + perceptual hashes.
     *
     * @return array{
     *     bytes: string,
     *     mime: string,
     *     extension: string,
     *     size: int,
     *     sha256: string,
     *     dhash: string,
     *     width: int,
     *     height: int
     * }
     */
    public function sanitize(UploadedFile $file, string $fieldName = 'photo', ?int $maxBytes = null): array
    {
        $realPath = $file->getRealPath();

        if ($realPath === false || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                $fieldName => ['The uploaded file could not be processed.'],
            ]);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($realPath);

        if (! is_string($detectedMime) || ! isset(self::ALLOWED_MIME_TO_EXTENSION[$detectedMime])) {
            throw ValidationException::withMessages([
                $fieldName => ['Only valid JPEG, PNG, or WebP images are allowed.'],
            ]);
        }

        $source = match ($detectedMime) {
            'image/jpeg' => @imagecreatefromjpeg($realPath),
            'image/png' => @imagecreatefrompng($realPath),
            'image/webp' => @imagecreatefromwebp($realPath),
            default => false,
        };

        if (! $source instanceof GdImage) {
            throw ValidationException::withMessages([
                $fieldName => ['The uploaded file is not a valid raster image.'],
            ]);
        }

        $image = $this->downscaleIfNeeded($source, self::MAX_STORED_EDGE);
        if ($image !== $source) {
            imagedestroy($source);
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $dhash = $this->computeDHashFromGd($image);

        if ($detectedMime === 'image/png' || $detectedMime === 'image/webp') {
            imagepalettetotruecolor($image);
            imagealphablending($image, true);
            imagesavealpha($image, true);
        }

        ob_start();
        $ok = match ($detectedMime) {
            'image/jpeg' => imagejpeg($image, null, 85),
            'image/png' => imagepng($image, null, 6),
            'image/webp' => imagewebp($image, null, 85),
            default => false,
        };
        $binary = ob_get_clean();
        imagedestroy($image);

        if (! $ok || ! is_string($binary) || $binary === '') {
            throw ValidationException::withMessages([
                $fieldName => ['Unable to sanitize the uploaded image.'],
            ]);
        }

        $limit = $maxBytes ?? (int) config('symbolon.max_photo_bytes', 10 * 1024 * 1024);

        if (strlen($binary) > $limit) {
            throw ValidationException::withMessages([
                $fieldName => ['The processed image exceeds the maximum allowed size.'],
            ]);
        }

        return [
            'bytes' => $binary,
            'mime' => $detectedMime,
            'extension' => self::ALLOWED_MIME_TO_EXTENSION[$detectedMime],
            'size' => strlen($binary),
            'sha256' => hash('sha256', $binary),
            'dhash' => $dhash,
            'width' => $width,
            'height' => $height,
        ];
    }

    /**
     * Computes a 64-bit perceptual difference hash (16-char hex) from a GD image.
     */
    public function computeDHashFromGd(GdImage $image): string
    {
        $small = imagecreatetruecolor(9, 8);
        imagecopyresampled($small, $image, 0, 0, 0, 0, 9, 8, imagesx($image), imagesy($image));

        $bits = '';
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $left = $this->pixelLuminance($small, $x, $y);
                $right = $this->pixelLuminance($small, $x + 1, $y);
                $bits .= $left > $right ? '1' : '0';
            }
        }
        imagedestroy($small);

        $hex = '';
        for ($i = 0; $i < 64; $i += 4) {
            $hex .= dechex((int) bindec(substr($bits, $i, 4)));
        }

        return $hex;
    }

    public function hammingDistance(string $hexA, string $hexB): int
    {
        if (strlen($hexA) !== 16 || strlen($hexB) !== 16) {
            return 64;
        }

        $distance = 0;
        for ($i = 0; $i < 16; $i++) {
            $xor = hexdec($hexA[$i]) ^ hexdec($hexB[$i]);
            $distance += substr_count(decbin($xor), '1');
        }

        return $distance;
    }

    private function downscaleIfNeeded(GdImage $source, int $maxEdge): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $longest = max($width, $height);

        if ($longest <= $maxEdge) {
            return $source;
        }

        $ratio = $maxEdge / $longest;
        $newW = max(1, (int) round($width * $ratio));
        $newH = max(1, (int) round($height * $ratio));

        $resized = imagecreatetruecolor($newW, $newH);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $source, 0, 0, 0, 0, $newW, $newH, $width, $height);

        return $resized;
    }

    private function pixelLuminance(GdImage $image, int $x, int $y): float
    {
        $rgb = imagecolorat($image, $x, $y);
        $r = ($rgb >> 16) & 0xFF;
        $g = ($rgb >> 8) & 0xFF;
        $b = $rgb & 0xFF;

        return 0.299 * $r + 0.587 * $g + 0.114 * $b;
    }
}
