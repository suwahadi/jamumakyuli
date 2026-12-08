<?php

declare(strict_types=1);

namespace App\Services;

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
        $paths = [];

        try {
            foreach ($photos as $photo) {
                $paths[] = store_webp($photo, self::FOLDER);
            }

            return DB::transaction(function () use ($paths): Collection {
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
