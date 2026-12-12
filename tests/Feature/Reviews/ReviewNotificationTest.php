<?php

declare(strict_types=1);

namespace Tests\Feature\Reviews;

use App\Livewire\NotificationBell;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use App\Services\ReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ReviewNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function createReview(int $rating = 5, string $productName = 'Jamu Manjakani'): Review
    {
        $buyer = User::factory()->create();
        $product = Product::factory()->inStock()->create(['name' => $productName]);
        $order = Order::factory()->delivered()->create(['user_id' => $buyer->id, 'customer_email' => $buyer->email]);
        $order->items()->create(['product_id' => $product->id, 'variant_id' => null, 'price' => 85_000, 'quantity' => 1, 'total' => 85_000]);

        return app(ReviewService::class)->create($buyer, $product, ['rating' => $rating, 'body' => 'Rasanya enak dan segar sekali.']);
    }

    public function test_new_review_notifies_every_admin_only(): void
    {
        $admins = User::factory()->admin()->count(2)->create();
        $customer = User::factory()->create();

        $review = $this->createReview(5, 'Jamu Manjakani');

        foreach ($admins as $admin) {
            $this->assertSame(1, $admin->notifications()->count());
            $data = $admin->notifications()->first()->data;
            $this->assertSame('review_created', $data['type']);
            $this->assertSame($review->id, $data['review_id']);
            $this->assertSame('Ulasan baru', $data['title']);
            $this->assertSame('Ulasan baru ★5 untuk Jamu Manjakani.', $data['message']);
        }

        $this->assertSame(0, $customer->notifications()->count());
        $this->assertSame(0, $review->user->notifications()->count());
    }

    public function test_author_update_does_not_notify(): void
    {
        $admin = User::factory()->admin()->create();
        $review = $this->createReview();
        $admin->notifications()->delete();

        app(ReviewService::class)->updateByAuthor($review, $review->user, ['rating' => 3, 'body' => 'Saya ubah ulasan saya di sini.']);

        $this->assertSame(0, $admin->notifications()->count());
    }

    public function test_bell_opens_admin_reviews_filtered_to_the_review(): void
    {
        $admin = User::factory()->admin()->create();
        $review = $this->createReview();
        $id = $admin->notifications()->value('id');

        Livewire::actingAs($admin)
            ->test(NotificationBell::class)
            ->call('open', $id)
            ->assertRedirect(route('admin.reviews.index', ['review' => $review->id]));
    }

    public function test_bell_ignores_deleted_review(): void
    {
        $admin = User::factory()->admin()->create();
        $review = $this->createReview();
        $id = $admin->notifications()->value('id');
        $review->delete();

        Livewire::actingAs($admin)
            ->test(NotificationBell::class)
            ->call('open', $id)
            ->assertNoRedirect();
    }

    public function test_admin_notifications_page_links_to_review(): void
    {
        $admin = User::factory()->admin()->create();
        $review = $this->createReview();
        $id = $admin->notifications()->value('id');

        Livewire::actingAs($admin)
            ->test('pages::admin.notifications.index')
            ->assertSee('Lihat ulasan')
            ->assertSeeHtml(e(route('admin.reviews.index', ['review' => $review->id])))
            ->call('open', $id)
            ->assertRedirect(route('admin.reviews.index', ['review' => $review->id]));
    }

    public function test_admin_notifications_page_handles_deleted_review(): void
    {
        $admin = User::factory()->admin()->create();
        $review = $this->createReview();
        $id = $admin->notifications()->value('id');
        $review->delete();

        Livewire::actingAs($admin)
            ->test('pages::admin.notifications.index')
            ->assertDontSee('Lihat ulasan')
            ->assertSee('Ulasan sudah dihapus')
            ->call('open', $id)
            ->assertNoRedirect();
    }
}
