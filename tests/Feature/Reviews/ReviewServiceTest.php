<?php

declare(strict_types=1);

namespace Tests\Feature\Reviews;

use App\Enums\OrderStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use App\Services\ReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ReviewServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function service(): ReviewService
    {
        return app(ReviewService::class);
    }

    private function purchase(User $user, Product $product, OrderStatus $status = OrderStatus::DELIVERED, ?string $guestEmail = null): Order
    {
        $order = Order::factory()->create([
            'user_id' => $guestEmail === null ? $user->id : null,
            'customer_email' => $guestEmail ?? $user->email,
            'status' => $status,
        ]);

        $order->items()->create(['product_id' => $product->id, 'variant_id' => null, 'price' => 85_000, 'quantity' => 1, 'total' => 85_000]);

        return $order;
    }

    private function photo(string $name = 'a.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 800, 600);
    }

    private function content(int $rating = 5): array
    {
        return ['rating' => $rating, 'body' => 'Rasanya enak dan segar sekali.'];
    }

    private function reviewWithImages(int $count): Review
    {
        $user = User::factory()->create();
        $product = Product::factory()->inStock()->create();
        $this->purchase($user, $product);

        $photos = array_map(fn (int $index) => $this->photo("foto-{$index}.jpg"), range(1, $count));

        return $this->service()->create($user, $product, $this->content(), $photos);
    }

    public function test_eligible_via_own_delivered_order(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->inStock()->create();
        $this->purchase($user, $product);

        $this->assertTrue($this->service()->canReview($user, $product));
    }

    public function test_eligible_via_guest_order_email_case_insensitive(): void
    {
        $user = User::factory()->create(['email' => 'siti@contoh.com']);
        $product = Product::factory()->inStock()->create();
        $this->purchase($user, $product, guestEmail: ' Siti@Contoh.COM ');

        $this->assertTrue($this->service()->canReview($user, $product));
    }

    #[DataProvider('otherStatuses')]
    public function test_not_eligible_for_other_statuses(OrderStatus $status): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->inStock()->create();
        $this->purchase($user, $product, $status);

        $this->assertFalse($this->service()->canReview($user, $product));
    }

    public static function otherStatuses(): array
    {
        return [
            [OrderStatus::PENDING],
            [OrderStatus::AWAITING_VERIFICATION],
            [OrderStatus::PAID],
            [OrderStatus::SHIPPED],
            [OrderStatus::CANCELLED],
        ];
    }

    public function test_not_eligible_for_a_different_product(): void
    {
        $user = User::factory()->create();
        $this->purchase($user, Product::factory()->inStock()->create());

        $this->assertFalse($this->service()->canReview($user, Product::factory()->inStock()->create()));
    }

    public function test_create_stores_review_with_webp_photos_and_qualifying_order(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->inStock()->create();
        $order = $this->purchase($user, $product);

        $review = $this->service()->create($user, $product, ['rating' => 4, 'body' => '  Rasanya enak dan segar sekali.  '], [$this->photo('a.jpg'), $this->photo('b.jpg')]);

        $this->assertSame(2, $review->images()->count());
        foreach ($review->images as $index => $image) {
            $this->assertStringStartsWith('reviews/', $image->path);
            $this->assertStringEndsWith('.webp', $image->path);
            $this->assertSame($index + 1, $image->sort_order);
            Storage::disk('public')->assertExists($image->path);
        }
        $this->assertSame($order->id, $review->order_id);
        $this->assertSame(4, $review->rating);
        $this->assertSame('Rasanya enak dan segar sekali.', $review->body);
        $this->assertTrue($review->is_visible);
    }

    public function test_create_rejects_ineligible_user(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->inStock()->create();
        $this->purchase($user, $product, OrderStatus::SHIPPED);

        try {
            $this->service()->create($user, $product, $this->content(), [$this->photo()]);
            $this->fail('Ulasan dari pembeli yang belum memenuhi syarat seharusnya ditolak.');
        } catch (BusinessRuleException $exception) {
            $this->assertSame('Ulasan bisa ditulis setelah pesanan produk ini diterima.', $exception->getMessage());
        }

        $this->assertSame(0, Review::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles('reviews'));
    }

    public function test_second_review_for_same_product_is_rejected_even_from_another_order(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->inStock()->create();
        $this->purchase($user, $product);
        $this->purchase($user, $product);
        $this->service()->create($user, $product, $this->content());

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Anda sudah mengulas produk ini.');

        $this->service()->create($user, $product, $this->content(3));
    }

    public function test_qualifying_order_is_latest_delivered(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->inStock()->create();
        $this->purchase($user, $product);
        $latest = $this->purchase($user, $product);
        $this->purchase($user, $product, OrderStatus::SHIPPED);

        $this->assertSame($latest->id, $this->service()->qualifyingOrder($user, $product)?->id);
    }

    public function test_create_rejects_more_than_three_photos_without_leaving_files(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->inStock()->create();
        $this->purchase($user, $product);

        try {
            $this->service()->create($user, $product, $this->content(), [$this->photo('a.jpg'), $this->photo('b.jpg'), $this->photo('c.jpg'), $this->photo('d.jpg')]);
            $this->fail('Empat foto seharusnya ditolak.');
        } catch (BusinessRuleException $exception) {
            $this->assertSame('Maksimal 3 foto per ulasan.', $exception->getMessage());
        }

        $this->assertSame(0, Review::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles('reviews'));
    }

    public function test_author_update_respects_photo_total(): void
    {
        $review = $this->reviewWithImages(2);
        $removed = $review->images->first();

        $review = $this->service()->updateByAuthor($review, $review->user, $this->content(3), [$this->photo('c.jpg'), $this->photo('d.jpg')], [$removed->id]);

        $this->assertSame(3, $review->images()->count());
        Storage::disk('public')->assertMissing($removed->path);
        $this->assertSame(3, $review->rating);

        try {
            $this->service()->updateByAuthor($review, $review->user, $this->content(), [$this->photo('e.jpg')]);
            $this->fail('Foto keempat seharusnya ditolak.');
        } catch (BusinessRuleException $exception) {
            $this->assertSame('Maksimal 3 foto per ulasan.', $exception->getMessage());
        }

        $this->assertSame(3, $review->images()->count());
        $this->assertCount(3, Storage::disk('public')->allFiles('reviews'));
        $this->assertSame(3, $review->fresh()->rating);
    }

    public function test_author_update_keeps_hidden_review_hidden(): void
    {
        $review = $this->reviewWithImages(0);
        $this->service()->setVisible($review, false);

        $review = $this->service()->updateByAuthor($review->fresh(), $review->user, ['rating' => 2, 'body' => 'Saya ubah ulasan saya di sini.']);

        $this->assertFalse($review->fresh()->is_visible);
        $this->assertSame('Saya ubah ulasan saya di sini.', $review->fresh()->body);
    }

    public function test_author_cannot_update_someone_elses_review(): void
    {
        $review = $this->reviewWithImages(0);

        try {
            $this->service()->updateByAuthor($review, User::factory()->create(), $this->content(1));
            $this->fail('Pengguna lain seharusnya tidak bisa mengubah ulasan.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertSame(5, $review->fresh()->rating);
    }

    public function test_admin_update_changes_text_and_removes_selected_images(): void
    {
        $review = $this->reviewWithImages(2);
        [$removed, $kept] = $review->images->all();

        $this->service()->updateByAdmin($review, ['rating' => 3, 'body' => 'Diubah admin karena salah ketik.'], [$removed->id]);

        $review->refresh();
        $this->assertSame(3, $review->rating);
        $this->assertSame('Diubah admin karena salah ketik.', $review->body);
        $this->assertSame([$kept->id], $review->images()->pluck('id')->all());
        Storage::disk('public')->assertMissing($removed->path);
        Storage::disk('public')->assertExists($kept->path);
    }

    public function test_set_visible_and_delete(): void
    {
        $review = $this->reviewWithImages(1);
        $path = $review->images->first()->path;

        $this->service()->setVisible($review, false);
        $this->assertFalse($review->fresh()->is_visible);
        $this->service()->setVisible($review, true);
        $this->assertTrue($review->fresh()->is_visible);

        $this->service()->delete($review);

        $this->assertSame(0, Review::query()->count());
        Storage::disk('public')->assertMissing($path);
    }

    public function test_summary_counts_only_visible_reviews(): void
    {
        $product = Product::factory()->inStock()->create();
        Review::factory()->for($product)->create(['rating' => 5]);
        Review::factory()->for($product)->create(['rating' => 5]);
        Review::factory()->for($product)->create(['rating' => 4]);
        Review::factory()->for($product)->hidden()->create(['rating' => 1]);
        Review::factory()->create(['rating' => 1]);

        $this->assertSame([
            'average' => 4.7,
            'count' => 3,
            'distribution' => [5 => 2, 4 => 1, 3 => 0, 2 => 0, 1 => 0],
        ], $this->service()->summary($product));
    }

    public function test_summary_of_product_without_reviews(): void
    {
        $this->assertSame([
            'average' => 0.0,
            'count' => 0,
            'distribution' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0],
        ], $this->service()->summary(Product::factory()->inStock()->create()));
    }
}
