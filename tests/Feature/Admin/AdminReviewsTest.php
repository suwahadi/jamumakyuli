<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use App\Support\AdminMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class AdminReviewsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function adminPage(): Testable
    {
        return Livewire::actingAs(User::factory()->admin()->create())
            ->test('pages::admin.reviews.index');
    }

    private function reviewWithImages(int $count, array $attributes = []): Review
    {
        $review = Review::factory()->create($attributes);

        foreach (range(1, $count) as $index) {
            if ($count === 0) {
                break;
            }

            $path = "reviews/ulasan-{$review->id}-{$index}.webp";
            Storage::disk('public')->put($path, 'webp');
            $review->images()->create(['path' => $path, 'sort_order' => $index]);
        }

        return $review->load('images');
    }

    public function test_customer_cannot_open_admin_reviews(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.reviews.index'))
            ->assertForbidden();
    }

    public function test_admin_can_open_admin_reviews(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.reviews.index'))
            ->assertOk()
            ->assertSee('Ulasan');
    }

    public function test_menu_lists_reviews_after_testimonials(): void
    {
        $content = collect(AdminMenu::items())->firstWhere('group', 'Konten');

        $this->assertSame(['Halaman', 'Slide Hero', 'Testimoni', 'Ulasan', 'Sekilas Tentang'], array_column($content['items'], 'label'));
        $this->assertSame('admin.reviews.index', $content['items'][3]['route']);
    }

    public function test_lists_reviews_with_full_buyer_identity(): void
    {
        $user = User::factory()->create(['name' => 'Siti Rahmawati', 'email' => 'siti@contoh.com']);
        $product = Product::factory()->inStock()->create(['name' => 'Jamu Uji Ulasan']);
        Review::factory()->for($user)->for($product)->create(['body' => 'Ramuannya wangi sekali dan segar.']);

        $this->adminPage()
            ->assertSee('Siti Rahmawati')
            ->assertSee('siti@contoh.com')
            ->assertSee('Jamu Uji Ulasan')
            ->assertSee('Ramuannya wangi sekali dan segar.');
    }

    public function test_filters_by_search_rating_status_and_single_review(): void
    {
        $five = Review::factory()->create(['rating' => 5, 'body' => 'Ulasan bintang lima tampil.']);
        $two = Review::factory()->create(['rating' => 2, 'body' => 'Ulasan bintang dua tampil.']);
        $hidden = Review::factory()->hidden()->create(['rating' => 4, 'body' => 'Ulasan tersembunyi admin.']);

        $page = $this->adminPage();

        $page->set('search', 'bintang dua')
            ->assertSee($two->body)->assertDontSee($five->body)->assertDontSee($hidden->body);

        $page->set('search', '')->set('rating', '5')
            ->assertSee($five->body)->assertDontSee($two->body)->assertDontSee($hidden->body);

        $page->set('rating', '')->set('status', 'hidden')
            ->assertSee($hidden->body)->assertDontSee($five->body)->assertDontSee($two->body);

        $page->set('status', 'visible')
            ->assertSee($five->body)->assertSee($two->body)->assertDontSee($hidden->body);

        $page->set('status', '')->set('reviewId', $two->id)
            ->assertSee($two->body)->assertDontSee($five->body)->assertSee('Tampilkan semua');

        $page->call('showAll')
            ->assertSet('reviewId', null)
            ->assertSee($five->body);
    }

    public function test_mobile_card_list_is_rendered(): void
    {
        $review = Review::factory()->create();

        $html = $this->adminPage()->html();

        $this->assertMatchesRegularExpression('/<ul[^>]*sm:hidden[^>]*>.*?wire:key="review-mobile-'.$review->id.'".*?toggleVisible\('.$review->id.'\).*?edit\('.$review->id.'\).*?confirmDelete\('.$review->id.'\)/s', $html);
        $this->assertMatchesRegularExpression('/hidden[^"]*sm:block/', $html);
    }

    public function test_toggle_visibility(): void
    {
        $review = Review::factory()->create();

        $page = $this->adminPage()->call('toggleVisible', $review->id);
        $this->assertFalse($review->fresh()->is_visible);

        $page->call('toggleVisible', $review->id);
        $this->assertTrue($review->fresh()->is_visible);
    }

    public function test_edit_updates_rating_body_and_removes_marked_images(): void
    {
        $review = $this->reviewWithImages(2, ['rating' => 5]);
        [$removed, $kept] = $review->images->all();

        $this->adminPage()
            ->call('edit', $review->id)
            ->assertSet('editRating', 5)
            ->assertSet('editBody', $review->body)
            ->set('editRating', 3)
            ->set('editBody', 'Diubah admin karena salah ketik.')
            ->call('toggleRemoveImage', $removed->id)
            ->call('save')
            ->assertHasNoErrors();

        $review->refresh();
        $this->assertSame(3, $review->rating);
        $this->assertSame('Diubah admin karena salah ketik.', $review->body);
        $this->assertSame([$kept->id], $review->images()->pluck('id')->all());
        Storage::disk('public')->assertMissing($removed->path);
    }

    public function test_edit_validates_rating_and_body(): void
    {
        $review = Review::factory()->create();

        $this->adminPage()
            ->call('edit', $review->id)
            ->set('editRating', 0)
            ->set('editBody', 'pendek')
            ->call('save')
            ->assertHasErrors(['editRating', 'editBody']);
    }

    public function test_delete_removes_review_and_files(): void
    {
        $review = $this->reviewWithImages(1);
        $path = $review->images->first()->path;

        $this->adminPage()
            ->call('confirmDelete', $review->id)
            ->call('delete');

        $this->assertSame(0, Review::query()->count());
        Storage::disk('public')->assertMissing($path);
    }
}
