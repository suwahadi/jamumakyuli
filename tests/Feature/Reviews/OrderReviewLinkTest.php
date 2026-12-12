<?php

declare(strict_types=1);

namespace Tests\Feature\Reviews;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderReviewLinkTest extends TestCase
{
    use RefreshDatabase;

    private function orderWith(User $buyer, Product $product, OrderStatus $status = OrderStatus::DELIVERED): Order
    {
        $order = Order::factory()->create(['user_id' => $buyer->id, 'customer_email' => $buyer->email, 'status' => $status]);
        $order->items()->create(['product_id' => $product->id, 'variant_id' => null, 'price' => 85_000, 'quantity' => 1, 'total' => 85_000]);

        return $order;
    }

    private function writeUrl(Product $product): string
    {
        return route('products.show', $product->slug).'?review=write#reviews';
    }

    public function test_delivered_order_shows_write_review_link_per_item(): void
    {
        $buyer = User::factory()->create();
        $product = Product::factory()->inStock()->create();
        $order = $this->orderWith($buyer, $product);

        $this->actingAs($buyer)
            ->get(route('dashboard.orders.show', $order->order_number))
            ->assertOk()
            ->assertSee('Tulis Ulasan')
            ->assertSee($this->writeUrl($product), false);
    }

    public function test_reviewed_item_shows_edit_review_link(): void
    {
        $buyer = User::factory()->create();
        $product = Product::factory()->inStock()->create();
        $order = $this->orderWith($buyer, $product);
        Review::factory()->for($buyer)->for($product)->create();

        $this->actingAs($buyer)
            ->get(route('dashboard.orders.show', $order->order_number))
            ->assertSee('Ubah Ulasan')
            ->assertDontSee('Tulis Ulasan');
    }

    #[DataProvider('notDelivered')]
    public function test_non_delivered_order_has_no_review_links(OrderStatus $status): void
    {
        $buyer = User::factory()->create();
        $product = Product::factory()->inStock()->create();
        $order = $this->orderWith($buyer, $product, $status);

        $this->actingAs($buyer)
            ->get(route('dashboard.orders.show', $order->order_number))
            ->assertDontSee('Tulis Ulasan')
            ->assertDontSee('?review=write', false);
    }

    public static function notDelivered(): array
    {
        return [[OrderStatus::PAID], [OrderStatus::SHIPPED]];
    }

    public function test_inactive_product_has_no_review_link(): void
    {
        $buyer = User::factory()->create();
        $product = Product::factory()->inStock()->create();
        $product->update(['is_active' => false]);
        $order = $this->orderWith($buyer, $product);

        $this->actingAs($buyer)
            ->get(route('dashboard.orders.show', $order->order_number))
            ->assertDontSee('Tulis Ulasan');
    }

    public function test_write_query_marks_auto_open_for_eligible_buyer(): void
    {
        $buyer = User::factory()->create();
        $product = Product::factory()->inStock()->create();
        $this->orderWith($buyer, $product);

        Livewire::withQueryParams(['review' => 'write'])
            ->actingAs($buyer)
            ->test('pages::storefront.product-reviews', ['product' => $product])
            ->assertSet('autoOpen', true)
            ->assertSeeHtml('data-review-autoopen');
    }

    public function test_write_query_ignored_for_ineligible_user(): void
    {
        $product = Product::factory()->inStock()->create();

        Livewire::withQueryParams(['review' => 'write'])
            ->actingAs(User::factory()->create())
            ->test('pages::storefront.product-reviews', ['product' => $product])
            ->assertSet('autoOpen', false)
            ->assertDontSeeHtml('data-review-autoopen');
    }

    public function test_without_query_does_not_auto_open(): void
    {
        $buyer = User::factory()->create();
        $product = Product::factory()->inStock()->create();
        $this->orderWith($buyer, $product);

        Livewire::actingAs($buyer)
            ->test('pages::storefront.product-reviews', ['product' => $product])
            ->assertSet('autoOpen', false);
    }
}
