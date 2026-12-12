<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Review extends Model
{
    use HasFactory;

    public const MAX_PHOTOS = 3;

    public const BODY_MIN = 10;

    public const BODY_MAX = 1000;

    protected $fillable = [
        'product_id',
        'user_id',
        'order_id',
        'rating',
        'body',
        'is_visible',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (Review $review): void {
            $review->images()->get()->each->delete();
        });
    }

    public static function contentRules(): array
    {
        return [
            'rating' => ['required', 'integer', 'between:1,5'],
            'body' => ['required', 'string', 'min:'.self::BODY_MIN, 'max:'.self::BODY_MAX],
        ];
    }

    public static function photoRules(): array
    {
        return ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ReviewImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function scopeVisible(Builder $query): void
    {
        $query->where('is_visible', true);
    }

    protected function displayName(): Attribute
    {
        return Attribute::get(function (): string {
            $name = trim((string) $this->user?->name);

            if ($name === '' || filter_var($name, FILTER_VALIDATE_EMAIL) !== false) {
                return 'Pembeli';
            }

            $words = preg_split('/\s+/u', $name);

            if (count($words) === 1) {
                return $words[0];
            }

            return $words[0].' '.mb_strtoupper(mb_substr((string) end($words), 0, 1)).'.';
        });
    }
}
