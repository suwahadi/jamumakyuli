<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Models\Order;
use App\Models\Product;
use App\Services\CartService;
use App\Services\ShippingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class JntOnlyTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_jnt_is_offered(): void
    {
        $codes = collect(app(ShippingService::class)->tariffs(17641, 1000))
            ->pluck('code')->unique()->values()->all();

        $this->assertSame(['jnt'], $codes);
    }

    public function test_checkout_auto_selects_jnt_after_address(): void
    {
        $product = Product::factory()->create(['is_active' => true, 'stock' => 10, 'weight' => 1000]);
        app(CartService::class)->add($product->id);

        Livewire::test('pages::storefront.checkout')
            ->set('provinceId', 10)
            ->set('cityId', 138)
            ->set('districtId', 1348)
            ->set('subDistrictId', 17641)
            ->assertSet('courier', 'jnt')
            ->assertSeeHtml('jnt.svg')
            ->assertDontSeeHtml('jne.svg');
    }

    public function test_quote_rejects_jne(): void
    {
        $this->expectException(BusinessRuleException::class);

        app(ShippingService::class)->quote(17641, 1000, 'jne');
    }

    public function test_old_jne_order_keeps_label(): void
    {
        $order = Order::factory()->create(['shipping_courier' => 'jne', 'shipping_service' => 'REG']);

        $this->assertSame('JNE REG', $order->shippingCourierName());
    }

    public function test_trust_bar_mentions_only_jnt(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Lewat J&amp;T', false)
            ->assertDontSee('Lewat JNE');
    }
}
