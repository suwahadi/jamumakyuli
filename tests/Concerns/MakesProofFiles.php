<?php

declare(strict_types=1);

namespace Tests\Concerns;

use GdImage;
use Illuminate\Http\UploadedFile;
use ZipArchive;

trait MakesProofFiles
{
    protected function realJpeg(int $width = 800, int $height = 600, string $name = 'bukti.jpg'): UploadedFile
    {
        return $this->fileWithBytes($name, $this->encode($this->canvas($width, $height), 'jpeg'));
    }

    protected function realPng(int $width = 800, int $height = 600, string $name = 'bukti.png'): UploadedFile
    {
        return $this->fileWithBytes($name, $this->encode($this->canvas($width, $height), 'png'));
    }

    protected function realWebp(int $width = 800, int $height = 600, string $name = 'bukti.webp'): UploadedFile
    {
        return $this->fileWithBytes($name, $this->encode($this->canvas($width, $height), 'webp'));
    }

    protected function realGif(int $width = 80, int $height = 60, string $name = 'bukti.gif'): UploadedFile
    {
        return $this->fileWithBytes($name, $this->encode($this->canvas($width, $height), 'gif'));
    }

    protected function noisyJpeg(int $width, int $height): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                imagesetpixel($image, $x, $y, mt_rand(0, 0xFFFFFF));
            }
        }

        return $this->fileWithBytes('foto-hp.jpg', $this->encode($image, 'jpeg', 92));
    }

    protected function jpegWithExifOrientation(int $width, int $height, int $orientation): UploadedFile
    {
        $jpeg = $this->encode($this->canvas($width, $height), 'jpeg');

        $tiff = 'MM'."\x00\x2A".pack('N', 8)
            .pack('n', 1)
            .pack('n', 0x0112).pack('n', 3).pack('N', 1).pack('n', $orientation)."\x00\x00"
            .pack('N', 0);

        $payload = "Exif\x00\x00".$tiff;
        $segment = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

        return $this->fileWithBytes('foto-miring.jpg', substr($jpeg, 0, 2).$segment.substr($jpeg, 2));
    }

    protected function pngHeaderOnly(int $width, int $height): UploadedFile
    {
        $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        $bytes = "\x89PNG\r\n\x1A\n"
            .$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            .$chunk('IEND', '');

        return $this->fileWithBytes('raksasa.png', $bytes);
    }

    protected function docmWithMacro(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'proof');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('word/document.xml', '<w:document/>');
        $zip->addFromString('word/vbaProject.bin', 'Attribute VB_Name = "Module1"'."\n".'Sub AutoOpen()'."\n".'Shell "cmd.exe"'."\n".'End Sub');
        $zip->close();

        return new UploadedFile($path, 'bukti.docm', null, null, true);
    }

    protected function fileWithBytes(string $name, string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'proof');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function canvas(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 46, 125, 50));
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), intdiv($height, 2), imagecolorallocate($image, 240, 180, 200));

        return $image;
    }

    private function encode(GdImage $image, string $format, int $quality = 85): string
    {
        ob_start();

        match ($format) {
            'jpeg' => imagejpeg($image, null, $quality),
            'png' => imagepng($image),
            'webp' => imagewebp($image, null, $quality),
            'gif' => imagegif($image),
        };

        return (string) ob_get_clean();
    }
}
