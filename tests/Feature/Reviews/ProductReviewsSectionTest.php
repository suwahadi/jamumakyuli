<?php

declare(strict_types=1);

namespace Tests\Feature\Reviews;

use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ProductReviewsSectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function product(): Product
    {
        return Product::factory()->inStock()->create();
    }

    private function section(Product $product, ?User $user = null): Testable
    {
        $tester = $user ? Livewire::actingAs($user) : Livewire::withoutLazyLoading();

        return $tester->test('pages::storefront.product-reviews', ['product' => $product]);
    }

    private function deliveredBuyer(Product $product): User
    {
        $buyer = User::factory()->create();
        $order = Order::factory()->delivered()->create(['user_id' => $buyer->id, 'customer_email' => $buyer->email]);
        $order->items()->create(['product_id' => $product->id, 'variant_id' => null, 'price' => 85_000, 'quantity' => 1, 'total' => 85_000]);

        return $buyer;
    }

    public function test_product_page_renders_reviews_section_below_details(): void
    {
        $product = $this->product();

        $html = $this->get(route('products.show', $product->slug))->assertOk()->getContent();

        $this->assertNotFalse(strpos($html, 'ULASAN PEMBELI'));
        $this->assertLessThan(strpos($html, 'ULASAN PEMBELI'), strpos($html, 'DETAIL PRODUK'));
        $this->assertStringContainsString('id="reviews"', $html);
    }

    public function test_summary_and_list_show_visible_reviews_only(): void
    {
        $product = $this->product();
        Review::factory()->for($product)->create(['rating' => 5, 'body' => 'Ulasan bintang lima yang tampil.']);
        Review::factory()->for($product)->create(['rating' => 4, 'body' => 'Ulasan bintang empat yang tampil.']);
        Review::factory()->for($product)->hidden()->create(['rating' => 1, 'body' => 'Ulasan tersembunyi dari publik.']);

        $this->section($product)
            ->assertSee('4,5')
            ->assertSee('dari 2 ulasan')
            ->assertSee('Ulasan bintang lima yang tampil.')
            ->assertSee('Ulasan bintang empat yang tampil.')
            ->assertDontSee('Ulasan tersembunyi dari publik.');
    }

    public function test_list_shows_five_then_load_more_adds_five(): void
    {
        $product = $this->product();
        Review::factory()->for($product)->count(12)->create();

        $page = $this->section($product);
        $this->assertSame(5, substr_count($page->html(), 'data-review-rating'));
        $page->assertSee('Tampilkan lebih banyak');

        $page->call('loadMore');
        $this->assertSame(10, substr_count($page->html(), 'data-review-rating'));

        $page->call('loadMore');
        $this->assertSame(12, substr_count($page->html(), 'data-review-rating'));
        $page->assertDontSee('Tampilkan lebih banyak');
    }

    public function test_buyer_name_is_masked_and_email_never_shown(): void
    {
        $product = $this->product();
        $user = User::factory()->create(['name' => 'Siti Rahmawati', 'email' => 'siti.rahma@contoh.com']);
        Review::factory()->for($product)->for($user)->create();

        $this->section($product)
            ->assertSee('Siti R.')
            ->assertSee('Pembeli Terverifikasi')
            ->assertDontSee('Siti Rahmawati')
            ->assertDontSee('siti.rahma@contoh.com');
    }

    public function test_body_is_escaped_and_keeps_line_breaks(): void
    {
        $product = $this->product();
        Review::factory()->for($product)->create(['body' => "Mantap<script>alert(1)</script>\nBaris dua"]);

        $this->section($product)
            ->assertDontSeeHtml('<script>alert(1)</script>')
            ->assertSeeHtml('&lt;script&gt;alert(1)&lt;/script&gt;<br />')
            ->assertSee('Baris dua');
    }

    public function test_photos_open_in_lightbox(): void
    {
        $product = $this->product();
        $review = Review::factory()->for($product)->create();
        $review->images()->create(['path' => 'reviews/foto-uji.webp', 'sort_order' => 1]);

        $this->section($product)
            ->assertSeeHtml('reviews/foto-uji.webp')
            ->assertSeeHtml('productLightbox(');
    }

    public function test_own_hidden_review_visible_only_to_author(): void
    {
        $product = $this->product();
        $author = User::factory()->create();
        Review::factory()->for($product)->for($author)->hidden()->create(['rating' => 1, 'body' => 'Ulasan saya yang disembunyikan.']);
        Review::factory()->for($product)->create(['rating' => 5]);

        $this->section($product, $author)
            ->assertSee('Ulasan saya yang disembunyikan.')
            ->assertSee('Disembunyikan admin')
            ->assertSee('dari 1 ulasan')
            ->assertSee('Ubah');

        $this->section($product, User::factory()->create())
            ->assertDontSee('Ulasan saya yang disembunyikan.')
            ->assertDontSee('Disembunyikan admin');

        $this->section($product)
            ->assertDontSee('Ulasan saya yang disembunyikan.');
    }

    public function test_own_visible_review_is_pinned_once(): void
    {
        $product = $this->product();
        $author = User::factory()->create();
        Review::factory()->for($product)->for($author)->create(['body' => 'Ulasan milik saya sendiri.']);
        Review::factory()->for($product)->count(2)->create();

        $html = $this->section($product, $author)->html();

        $this->assertSame(1, substr_count($html, 'Ulasan milik saya sendiri.'));
        $this->assertSame(3, substr_count($html, 'data-review-rating'));
    }

    public function test_guest_sees_login_prompt_that_returns_to_reviews(): void
    {
        $product = $this->product();

        $this->section($product)
            ->assertSee('Masuk untuk menulis ulasan')
            ->assertSeeHtml(e(route('products.reviews.login', $product->slug)));

        $this->get(route('products.reviews.login', $product->slug))->assertRedirect(route('login'));
        $this->assertSame(route('products.show', $product->slug).'#reviews', session('url.intended'));
    }

    public function test_eligible_buyer_sees_write_button(): void
    {
        $product = $this->product();

        $this->section($product, $this->deliveredBuyer($product))
            ->assertSee('Tulis Ulasan')
            ->assertDontSee('Masuk untuk menulis ulasan');
    }

    public function test_ineligible_buyer_sees_note(): void
    {
        $this->section($this->product(), User::factory()->create())
            ->assertSee('Ulasan bisa ditulis setelah pesanan produk ini diterima.')
            ->assertDontSee('Tulis Ulasan');
    }

    public function test_reviewer_sees_edit_not_write(): void
    {
        $product = $this->product();
        $buyer = $this->deliveredBuyer($product);
        Review::factory()->for($product)->for($buyer)->create();

        $this->section($product, $buyer)
            ->assertSee('Ubah')
            ->assertDontSee('Tulis Ulasan')
            ->assertDontSee('Ulasan bisa ditulis setelah pesanan produk ini diterima.');
    }

    public function test_empty_state(): void
    {
        $this->section($this->product())
            ->assertSee('Belum ada ulasan untuk produk ini.')
            ->assertDontSee('dari 0 ulasan');
    }
}
