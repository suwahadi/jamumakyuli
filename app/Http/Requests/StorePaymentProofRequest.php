<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\SafeImage;
use Illuminate\Foundation\Http\FormRequest;

class StorePaymentProofRequest extends FormRequest
{
    protected $errorBag = 'paymentProof';

    private const UPLOAD_MESSAGE = 'Unggah gambar JPG, PNG, atau WebP maksimal 5 MB.';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'proof' => [
                'bail',
                'required',
                'file',
                'max:5120',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                new SafeImage,
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'proof.required' => 'Pilih gambar bukti transfer.',
            'proof.file' => self::UPLOAD_MESSAGE,
            'proof.uploaded' => self::UPLOAD_MESSAGE,
            'proof.max' => self::UPLOAD_MESSAGE,
            'proof.mimes' => self::UPLOAD_MESSAGE,
            'proof.mimetypes' => self::UPLOAD_MESSAGE,
        ];
    }
}
