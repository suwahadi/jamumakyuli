<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Testimonial;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class TestimonialService
{
    private const FOLDER = 'testimonials';

    public function createFromPhotos(array $photos): Collection
    {
        $this->ensureCapacityFor(count($photos));

        $paths = [];

        try {
            foreach ($photos as $photo) {
                $paths[] = store_webp($photo, self::FOLDER);
            }

            return DB::transaction(function () use ($paths): Collection {
                $this->ensureCapacityFor(count($paths), lock: true);
                $sortOrder = (int) Testimonial::query()->max('sort_order');
                $created = collect();

                foreach ($paths as $path) {
                    $created->push(Testimonial::query()->create([
                        'image' => $path,
                        'is_active' => true,
                        'sort_order' => ++$sortOrder,
                    ]));
                }

                return $created;
            });
        } catch (Throwable $exception) {
            foreach ($paths as $path) {
                delete_webp($path);
            }

            throw $exception;
        }
    }

    private function ensureCapacityFor(int $incoming, bool $lock = false): void
    {
        $existing = Testimonial::query()->when($lock, fn ($query) => $query->lockForUpdate())->count();
        $remaining = Testimonial::MAX_ITEMS - $existing;

        if ($incoming <= $remaining) {
            return;
        }

        throw new BusinessRuleException($remaining > 0
            ? 'Maksimal '.Testimonial::MAX_ITEMS.' testimoni. Sisa slot '.$remaining.'.'
            : 'Maksimal '.Testimonial::MAX_ITEMS.' testimoni. Hapus salah satu dahulu.');
    }

    public function update(Testimonial $testimonial, array $data, ?UploadedFile $photo = null): Testimonial
    {
        $previousImage = $testimonial->image;
        $newImage = $photo !== null ? store_webp($photo, self::FOLDER) : null;

        try {
            $testimonial->update($newImage !== null ? [...$data, 'image' => $newImage] : $data);
        } catch (Throwable $exception) {
            delete_webp($newImage);

            throw $exception;
        }

        if ($newImage !== null) {
            delete_webp($previousImage);
        }

        return $testimonial;
    }

    public function setActive(Testimonial $testimonial, bool $active): void
    {
        $testimonial->update(['is_active' => $active]);
    }

    public function delete(Testimonial $testimonial): void
    {
        $testimonial->delete();
    }
}
