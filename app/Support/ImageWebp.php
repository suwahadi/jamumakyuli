<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\ImageProcessingException;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ImageWebp
{
    private const BYTES_PER_PIXEL = 5;

    private const MEMORY_HEADROOM = 32 * 1024 * 1024;

    public static function store(
        UploadedFile $file,
        string $folder = 'products',
        int $maxSide = 1600,
        int $quality = 82,
        string $diskName = 'public',
    ): string {
        $realPath = $file->getRealPath();

        if ($realPath === false || ! is_file($realPath)) {
            throw new ImageProcessingException('Berkas gambar tidak dapat dibaca.');
        }

        $info = @getimagesize($realPath);
        $type = $info[2] ?? null;

        if (! in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            throw new ImageProcessingException('Format gambar tidak didukung. Gunakan JPG, PNG, atau WebP.');
        }

        self::ensureMemoryFor((int) $info[0], (int) $info[1]);

        $src = self::decode($type, $realPath);

        imagepalettetotruecolor($src);

        $width = imagesx($src);
        $height = imagesy($src);
        $scale = min(1.0, $maxSide / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $dst = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $newWidth, $newHeight, $transparent);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        imagedestroy($src);

        if ($type === IMAGETYPE_JPEG) {
            $dst = self::applyExifOrientation($dst, $realPath);
        }

        ob_start();
        imagewebp($dst, null, $quality);
        $binary = (string) ob_get_clean();
        imagedestroy($dst);

        $disk = Storage::disk($diskName);
        do {
            $name = Str::lower(Str::random(15)).'.webp';
            $path = "{$folder}/{$name}";
        } while ($disk->exists($path));

        $disk->put($path, $binary);

        return $path;
    }

    private static function decode(int $type, string $path): GdImage
    {
        set_error_handler(static function (): never {
            throw new ImageProcessingException('Gagal memproses gambar.');
        });

        try {
            $image = match ($type) {
                IMAGETYPE_JPEG => imagecreatefromjpeg($path),
                IMAGETYPE_PNG => imagecreatefrompng($path),
                IMAGETYPE_WEBP => imagecreatefromwebp($path),
                IMAGETYPE_GIF => imagecreatefromgif($path),
            };
        } finally {
            restore_error_handler();
        }

        if (! $image instanceof GdImage) {
            throw new ImageProcessingException('Gagal memproses gambar.');
        }

        return $image;
    }

    private static function ensureMemoryFor(int $width, int $height): void
    {
        $limit = self::memoryLimitBytes();

        if ($limit < 0) {
            return;
        }

        $needed = memory_get_usage() + $width * $height * self::BYTES_PER_PIXEL + self::MEMORY_HEADROOM;

        if ($needed > $limit) {
            @ini_set('memory_limit', (string) $needed);
        }
    }

    private static function memoryLimitBytes(): int
    {
        $value = trim((string) ini_get('memory_limit'));

        if ($value === '' || $value === '-1') {
            return -1;
        }

        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private static function applyExifOrientation(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $angle = match ((int) (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1)) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        if ($rotated === false) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }

    public static function delete(?string $path, string $diskName = 'public'): void
    {
        if (! filled($path)) {
            return;
        }

        $disk = Storage::disk($diskName);

        if ($disk->exists($path)) {
            $disk->delete($path);
        }
    }
}
