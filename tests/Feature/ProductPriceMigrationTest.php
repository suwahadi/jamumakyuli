<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductPriceMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const PRICES = [
        'jamu-paket-promil-ideal-bb-istri-di-bawah-60-kg' => [250000, 260000],
        'jamu-paket-promil-gemoy-bb-istri-di-atas-60-kg' => [250000, 260000],
        'jamu-manjakani' => [90000, 85000],
        'jamu-diet-herbal' => [90000, 85000],
        'jamu-sehat-pria' => [90000, 85000],
        'jamu-jsr' => [90000, 85000],
        'jamu-temulawak' => [70000, 85000],
    ];

    private function migration(): object
    {
        return require database_path('migrations/2026_12_08_000400_update_product_prices.php');
    }

    private function seedOldPrices(): void
    {
        foreach (self::PRICES as $slug => [$old]) {
            Product::factory()->create(['slug' => $slug, 'original_price' => $old, 'promo_price' => null]);
        }
    }

    private function priceOf(string $slug): int
    {
        return (int) Product::query()->where('slug', $slug)->value('original_price');
    }

    public function test_updates_prices(): void
    {
        $this->seedOldPrices();

        $this->migration()->up();

        foreach (self::PRICES as $slug => [, $new]) {
            $this->assertSame($new, $this->priceOf($slug), $slug);
        }
    }

    public function test_keeps_manually_changed_price(): void
    {
        $this->seedOldPrices();
        Product::query()->where('slug', 'jamu-jsr')->update(['original_price' => 95000]);

        $this->migration()->up();

        $this->assertSame(95000, $this->priceOf('jamu-jsr'));
        $this->assertSame(85000, $this->priceOf('jamu-manjakani'));
    }

    public function test_down_restores_prices(): void
    {
        $this->seedOldPrices();

        $this->migration()->up();
        $this->migration()->down();

        foreach (self::PRICES as $slug => [$old]) {
            $this->assertSame($old, $this->priceOf($slug), $slug);
        }
    }

    public function test_existing_order_items_unchanged(): void
    {
        $this->seedOldPrices();
        $product = Product::query()->where('slug', 'jamu-paket-promil-ideal-bb-istri-di-bawah-60-kg')->firstOrFail();
        $order = Order::factory()->create();
        $item = $order->items()->create(['product_id' => $product->id, 'variant_id' => null, 'price' => 250000, 'quantity' => 1, 'total' => 250000]);

        $this->migration()->up();

        $this->assertSame(250000, $item->fresh()->price);
        $this->assertSame(260000, $product->fresh()->original_price);
    }
}
