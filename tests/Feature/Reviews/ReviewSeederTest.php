<?php

declare(strict_types=1);

namespace Tests\Feature\Reviews;

use App\Models\Product;
use App\Models\Review;
use App\Models\ReviewImage;
use App\Models\User;
use App\Services\ReviewService;
use Database\Seeders\ReviewSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReviewSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_refuses_in_production(): void
    {
        Product::factory()->inStock()->count(2)->create();
        $users = User::query()->count();
        $this->app['env'] = 'production';

        $this->app->make(ReviewSeeder::class)->run();

        $this->assertSame(0, Review::query()->count());
        $this->assertSame($users, User::query()->count());
    }

    public function test_seeds_eligible_reviews_locally(): void
    {
        Product::factory()->inStock()->count(3)->create();

        $this->seed(ReviewSeeder::class);

        $this->assertSame(12, User::query()->where('email', 'like', '%@ulasan.test')->count());
        $this->assertGreaterThan(0, Review::query()->count());

        $service = app(ReviewService::class);

        foreach (Review::query()->with(['user', 'product'])->get() as $review) {
            $this->assertTrue($service->canReview($review->user, $review->product));
            $this->assertGreaterThanOrEqual(1, $review->rating);
            $this->assertLessThanOrEqual(5, $review->rating);
            $this->assertGreaterThanOrEqual(10, mb_strlen($review->body));
            $this->assertLessThanOrEqual(1000, mb_strlen($review->body));
            $this->assertNotNull($review->order_id);
        }

        $this->assertSame(
            Review::query()->count(),
            Review::query()->select('product_id', 'user_id')->distinct()->get()->count(),
        );

        foreach (ReviewImage::query()->get() as $image) {
            $this->assertStringEndsWith('.webp', $image->path);
            Storage::disk('public')->assertExists($image->path);
        }
    }

    public function test_rerun_replaces_previous_seed_data(): void
    {
        Product::factory()->inStock()->count(3)->create();

        $this->seed(ReviewSeeder::class);
        $this->seed(ReviewSeeder::class);

        $this->assertSame(12, User::query()->where('email', 'like', '%@ulasan.test')->count());
        $this->assertCount(ReviewImage::query()->count(), Storage::disk('public')->allFiles('reviews'));
    }

    public function test_review_bodies_do_not_repeat_within_a_product(): void
    {
        Product::factory()->inStock()->count(8)->create();

        $this->seed(ReviewSeeder::class);

        foreach (Review::query()->get()->groupBy('product_id') as $reviews) {
            $this->assertSame($reviews->count(), $reviews->pluck('body')->unique()->count());
        }
    }

    public function test_skips_inactive_products(): void
    {
        $inactive = Product::factory()->inStock()->create();
        $inactive->update(['is_active' => false]);

        $this->seed(ReviewSeeder::class);

        $this->assertSame(0, Review::query()->where('product_id', $inactive->id)->count());
    }

    public function test_not_registered_in_database_seeder(): void
    {
        $this->assertStringNotContainsString('ReviewSeeder', file_get_contents(database_path('seeders/DatabaseSeeder.php')));
    }
}
