<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ReviewService
{
    public const NOT_ELIGIBLE_MESSAGE = 'Ulasan bisa ditulis setelah pesanan produk ini diterima.';

    public const ALREADY_REVIEWED_MESSAGE = 'Anda sudah mengulas produk ini.';

    public const TOO_MANY_PHOTOS_MESSAGE = 'Maksimal 3 foto per ulasan.';

    private const FOLDER = 'reviews';

    public function __construct(private readonly WebNotificationService $notifications) {}

    public function canReview(User $user, Product $product): bool
    {
        return $this->deliveredPurchases($user, $product)->exists();
    }

    public function qualifyingOrder(User $user, Product $product): ?Order
    {
        return $this->deliveredPurchases($user, $product)->latest('id')->first();
    }

    public function hasReviewed(User $user, Product $product): bool
    {
        return Review::query()->where('user_id', $user->id)->where('product_id', $product->id)->exists();
    }

    public function create(User $user, Product $product, array $data, array $photos = []): Review
    {
        if (! $this->canReview($user, $product)) {
            throw new BusinessRuleException(self::NOT_ELIGIBLE_MESSAGE);
        }

        if ($this->hasReviewed($user, $product)) {
            throw new BusinessRuleException(self::ALREADY_REVIEWED_MESSAGE);
        }

        $this->ensurePhotoLimit(count($photos));

        $orderId = $this->qualifyingOrder($user, $product)?->id;
        $paths = [];

        try {
            $paths = $this->storePhotos($photos);

            $review = DB::transaction(function () use ($user, $product, $data, $orderId, $paths): Review {
                $review = Review::query()->create([
                    'product_id' => $product->id,
                    'user_id' => $user->id,
                    'order_id' => $orderId,
                    'rating' => (int) $data['rating'],
                    'body' => trim((string) $data['body']),
                    'is_visible' => true,
                ]);

                foreach ($paths as $index => $path) {
                    $review->images()->create(['path' => $path, 'sort_order' => $index + 1]);
                }

                return $review;
            });
        } catch (QueryException $exception) {
            $this->discard($paths);

            if ($this->hasReviewed($user, $product)) {
                throw new BusinessRuleException(self::ALREADY_REVIEWED_MESSAGE, previous: $exception);
            }

            throw $exception;
        } catch (Throwable $exception) {
            $this->discard($paths);

            throw $exception;
        }

        $review->load(['images', 'product']);
        $this->notifications->reviewCreated($review);

        return $review;
    }

    public function updateByAuthor(Review $review, User $author, array $data, array $newPhotos = [], array $removeImageIds = []): Review
    {
        abort_unless($review->user_id === $author->id, 403);

        return $this->applyChanges($review, $data, $newPhotos, $removeImageIds);
    }

    public function updateByAdmin(Review $review, array $data, array $removeImageIds = []): Review
    {
        return $this->applyChanges($review, $data, [], $removeImageIds);
    }

    public function setVisible(Review $review, bool $visible): void
    {
        $review->update(['is_visible' => $visible]);
    }

    public function delete(Review $review): void
    {
        $review->delete();
    }

    public function summary(Product $product): array
    {
        $distribution = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];

        $totals = Review::query()
            ->where('product_id', $product->id)
            ->visible()
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        foreach ($totals as $rating => $total) {
            if (isset($distribution[(int) $rating])) {
                $distribution[(int) $rating] = (int) $total;
            }
        }

        $count = array_sum($distribution);
        $points = 0;

        foreach ($distribution as $rating => $total) {
            $points += $rating * $total;
        }

        return [
            'average' => $count > 0 ? round($points / $count, 1) : 0.0,
            'count' => $count,
            'distribution' => $distribution,
        ];
    }

    private function deliveredPurchases(User $user, Product $product): Builder
    {
        $email = mb_strtolower(trim((string) $user->email));

        return Order::query()
            ->where('status', OrderStatus::DELIVERED)
            ->whereHas('items', fn (Builder $items) => $items->where('product_id', $product->id))
            ->where(function (Builder $owner) use ($user, $email): void {
                $owner->where('user_id', $user->id);

                if ($email !== '') {
                    $owner->orWhereRaw('LOWER(TRIM(customer_email)) = ?', [$email]);
                }
            });
    }

    private function applyChanges(Review $review, array $data, array $newPhotos, array $removeImageIds): Review
    {
        $removable = $review->images()->whereKey($removeImageIds)->get();
        $remaining = $review->images()->reorder()->count() - $removable->count();

        $this->ensurePhotoLimit($remaining + count($newPhotos));

        $paths = [];

        try {
            $paths = $this->storePhotos($newPhotos);

            DB::transaction(function () use ($review, $data, $paths): void {
                $review->update([
                    'rating' => (int) $data['rating'],
                    'body' => trim((string) $data['body']),
                ]);

                $next = (int) $review->images()->reorder()->max('sort_order');

                foreach ($paths as $path) {
                    $review->images()->create(['path' => $path, 'sort_order' => ++$next]);
                }
            });
        } catch (Throwable $exception) {
            $this->discard($paths);

            throw $exception;
        }

        $removable->each->delete();

        return $review->refresh()->load('images');
    }

    private function ensurePhotoLimit(int $total): void
    {
        if ($total > Review::MAX_PHOTOS) {
            throw new BusinessRuleException(self::TOO_MANY_PHOTOS_MESSAGE);
        }
    }

    private function storePhotos(array $photos): array
    {
        $paths = [];

        try {
            foreach ($photos as $photo) {
                $paths[] = store_webp($photo, self::FOLDER);
            }
        } catch (Throwable $exception) {
            $this->discard($paths);

            throw $exception;
        }

        return $paths;
    }

    private function discard(array $paths): void
    {
        foreach ($paths as $path) {
            delete_webp($path);
        }
    }
}
