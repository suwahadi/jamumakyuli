<?php

declare(strict_types=1);

namespace Tests\Feature\Reviews;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Review;
use App\Models\ReviewImage;
use App\Models\User;
use App\Support\Format;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReviewModelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    #[DataProvider('names')]
    public function test_display_name_is_masked(string $name, string $expected): void
    {
        $review = Review::factory()->for(User::factory()->state(['name' => $name]))->create();

        $this->assertSame($expected, $review->display_name);
    }

    public static function names(): array
    {
        return [
            ['Siti Rahmawati', 'Siti R.'],
            ['Siti Nur Aisyah', 'Siti A.'],
            ['  siti   rahma ', 'siti R.'],
            ['Budi', 'Budi'],
            ['Ásti ñora', 'Ásti Ñ.'],
            ['', 'Pembeli'],
            ['budi@contoh.com', 'Pembeli'],
        ];
    }

    private function imageWithFile(Review $review, string $path): ReviewImage
    {
        Storage::disk('public')->put($path, 'webp');

        return $review->images()->create(['path' => $path, 'sort_order' => 1]);
    }

    public function test_deleting_image_removes_file(): void
    {
        $image = $this->imageWithFile(Review::factory()->create(), 'reviews/a.webp');

        $image->delete();

        Storage::disk('public')->assertMissing('reviews/a.webp');
    }

    public function test_deleting_review_removes_its_image_files(): void
    {
        $review = Review::factory()->create();
        $this->imageWithFile($review, 'reviews/a.webp');
        $this->imageWithFile($review, 'reviews/b.webp');

        $review->delete();

        Storage::disk('public')->assertMissing('reviews/a.webp');
        Storage::disk('public')->assertMissing('reviews/b.webp');
        $this->assertSame(0, ReviewImage::query()->count());
    }

    public function test_deleting_user_removes_reviews_and_files(): void
    {
        $user = User::factory()->create();
        $review = Review::factory()->for($user)->create();
        $this->imageWithFile($review, 'reviews/c.webp');

        $user->delete();

        $this->assertSame(0, Review::query()->count());
        Storage::disk('public')->assertMissing('reviews/c.webp');
    }

    public function test_one_review_per_user_per_product_is_enforced_by_database(): void
    {
        $review = Review::factory()->create();

        $this->expectException(QueryException::class);

        Review::factory()->create(['product_id' => $review->product_id, 'user_id' => $review->user_id]);
    }

    public function test_short_date_format(): void
    {
        $this->assertSame('3 Des 2026', Format::tanggalSingkat('2026-12-03 10:00'));
    }

    public function test_delivered_order_state(): void
    {
        $this->assertSame(OrderStatus::DELIVERED, Order::factory()->delivered()->create()->status);
    }
}
