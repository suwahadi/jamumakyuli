<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use finfo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

final class SafeImage implements ValidationRule
{
    public const MAX_SIDE = 6000;

    public const MAX_PIXELS = 30_000_000;

    public const CODE_MARKERS = ['<?php', '<script', '<html', '__halt_compiler'];

    public const BLOCKED_EXTENSIONS = [
        'php', 'phtml', 'phar', 'pht', 'php3', 'php4', 'php5', 'php7', 'phps',
        'cgi', 'pl', 'py', 'sh', 'asp', 'aspx', 'jsp', 'exe', 'js', 'html', 'htm', 'svg',
    ];

    private const ALLOWED_TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    private const UNSAFE_MESSAGE = 'File tidak dikenali sebagai gambar yang aman.';

    private const SIZE_MESSAGE = 'Ukuran gambar terlalu besar. Maksimal 6000 piksel per sisi.';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail(self::UNSAFE_MESSAGE);

            return;
        }

        if ($this->hasBlockedExtension($value->getClientOriginalName())) {
            $fail(self::UNSAFE_MESSAGE);

            return;
        }

        $path = (string) $value->getRealPath();
        $info = @getimagesize($path);

        if ($info === false || ! in_array($info[2], self::ALLOWED_TYPES, true)) {
            $fail(self::UNSAFE_MESSAGE);

            return;
        }

        if ((new finfo(FILEINFO_MIME_TYPE))->file($path) !== image_type_to_mime_type($info[2])) {
            $fail(self::UNSAFE_MESSAGE);

            return;
        }

        [$width, $height] = $info;

        if ($width > self::MAX_SIDE || $height > self::MAX_SIDE || $width * $height > self::MAX_PIXELS) {
            $fail(self::SIZE_MESSAGE);

            return;
        }

        if ($this->containsCode((string) file_get_contents($path))) {
            $fail(self::UNSAFE_MESSAGE);
        }
    }

    private function hasBlockedExtension(string $originalName): bool
    {
        $segments = explode('.', mb_strtolower($originalName));
        array_shift($segments);

        return array_intersect($segments, self::BLOCKED_EXTENSIONS) !== [];
    }

    private function containsCode(string $contents): bool
    {
        foreach (self::CODE_MARKERS as $marker) {
            if (stripos($contents, $marker) !== false) {
                return true;
            }
        }

        return false;
    }
}
