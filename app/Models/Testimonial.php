<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Testimonial extends Model
{
    public const MAX_ITEMS = 18;

    protected $fillable = [
        'name',
        'role',
        'rating',
        'content',
        'image',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (Testimonial $testimonial): void {
            delete_webp($testimonial->image);
        });
    }

    protected function imageUrl(): Attribute
    {
        return Attribute::get(
            fn (): ?string => filled($this->image) ? Storage::disk('public')->url($this->image) : null,
        );
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    public function scopeShowcased(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $inner) => $inner->whereNotNull('image')->orWhereNotNull('content'))
            ->ordered();
    }
}
