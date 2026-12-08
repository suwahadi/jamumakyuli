<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Requests\StorePaymentProofRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesProofFiles;
use Tests\TestCase;

class SafeImageTest extends TestCase
{
    use MakesProofFiles;

    private const UPLOAD_MESSAGE = 'Unggah gambar JPG, PNG, atau WebP maksimal 5 MB.';

    private const UNSAFE_MESSAGE = 'File tidak dikenali sebagai gambar yang aman.';

    private const SIZE_MESSAGE = 'Ukuran gambar terlalu besar. Maksimal 6000 piksel per sisi.';

    private function validate(UploadedFile $file): \Illuminate\Validation\Validator
    {
        $request = new StorePaymentProofRequest;

        return Validator::make(['proof' => $file], $request->rules(), $request->messages());
    }

    public function test_accepts_real_jpeg_png_webp(): void
    {
        foreach ([$this->realJpeg(), $this->realPng(), $this->realWebp()] as $file) {
            $validator = $this->validate($file);
            $this->assertFalse($validator->fails(), $file->getClientOriginalName().': '.$validator->errors()->first('proof'));
        }
    }

    public function test_accepts_large_noisy_photo(): void
    {
        $validator = $this->validate($this->noisyJpeg(1200, 900));

        $this->assertFalse($validator->fails(), $validator->errors()->first('proof'));
    }

    public static function dangerousFiles(): array
    {
        return [
            'pdf' => ['pdf'],
            'office dengan makro' => ['docm'],
            'php berekstensi jpg' => ['php_as_jpg'],
            'jpeg polyglot berisi php' => ['jpeg_polyglot'],
            'gif berisi php' => ['gif_with_php'],
            'svg berisi script' => ['svg'],
            'html' => ['html'],
            'png terlalu lebar' => ['png_too_wide'],
            'png terlalu banyak piksel' => ['png_too_many_pixels'],
            'ekstensi ganda' => ['double_extension'],
            'file kosong' => ['empty'],
            'gif asli' => ['real_gif'],
        ];
    }

    private function dangerousFile(string $kind): UploadedFile
    {
        return match ($kind) {
            'pdf' => $this->fileWithBytes('bukti.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << >>\n%%EOF"),
            'docm' => $this->docmWithMacro(),
            'php_as_jpg' => $this->fileWithBytes('bukti.jpg', '<?php system($_GET[1]); ?>'),
            'jpeg_polyglot' => $this->fileWithBytes('bukti.jpg', file_get_contents($this->realJpeg()->getRealPath()).'<?php system($_GET[1]); ?>'),
            'gif_with_php' => $this->fileWithBytes('bukti.gif', file_get_contents($this->realGif()->getRealPath()).'<?php echo 1; ?>'),
            'svg' => $this->fileWithBytes('bukti.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            'html' => $this->fileWithBytes('bukti.html', '<html><body><script>alert(1)</script></body></html>'),
            'png_too_wide' => $this->pngHeaderOnly(6001, 10),
            'png_too_many_pixels' => $this->pngHeaderOnly(5500, 5500),
            'double_extension' => $this->realJpeg(name: 'bukti.php.jpg'),
            'empty' => $this->fileWithBytes('bukti.jpg', ''),
            'real_gif' => $this->realGif(),
        };
    }

    #[DataProvider('dangerousFiles')]
    public function test_rejects_dangerous_files(string $kind): void
    {
        $validator = $this->validate($this->dangerousFile($kind));

        $this->assertTrue($validator->fails());
        $this->assertTrue($validator->errors()->has('proof'));
    }

    public function test_messages_are_indonesian(): void
    {
        $this->assertSame(self::UPLOAD_MESSAGE, $this->validate($this->dangerousFile('pdf'))->errors()->first('proof'));
        $this->assertSame(self::SIZE_MESSAGE, $this->validate($this->dangerousFile('png_too_wide'))->errors()->first('proof'));
        $this->assertSame(self::UNSAFE_MESSAGE, $this->validate($this->dangerousFile('jpeg_polyglot'))->errors()->first('proof'));
        $this->assertSame(self::UNSAFE_MESSAGE, $this->validate($this->dangerousFile('double_extension'))->errors()->first('proof'));
    }

    public function test_requires_a_file(): void
    {
        $request = new StorePaymentProofRequest;
        $validator = Validator::make([], $request->rules(), $request->messages());

        $this->assertSame('Pilih gambar bukti transfer.', $validator->errors()->first('proof'));
    }

    public function test_uses_payment_proof_error_bag(): void
    {
        $this->assertSame('paymentProof', (new \ReflectionProperty(StorePaymentProofRequest::class, 'errorBag'))->getValue(new StorePaymentProofRequest));
    }
}
