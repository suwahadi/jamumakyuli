<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Payments\UniqueCodeGenerator;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UniqueCodeGeneratorTest extends TestCase
{
    use RefreshDatabase;

    private function range(int $min, int $max): void
    {
        SettingService::set('unique_code_min', (string) $min);
        SettingService::set('unique_code_max', (string) $max);
    }

    private function generate(): int
    {
        return app(UniqueCodeGenerator::class)->generate();
    }

    public function test_generates_code_within_range(): void
    {
        $this->range(10, 20);

        foreach (range(1, 20) as $ignored) {
            $code = $this->generate();
            $this->assertGreaterThanOrEqual(10, $code);
            $this->assertLessThanOrEqual(20, $code);
        }
    }

    public function test_skips_codes_of_open_transfer_orders(): void
    {
        $this->range(1, 3);
        Order::factory()->transfer()->create(['unique_code' => 1]);
        Order::factory()->awaitingVerification()->create(['unique_code' => 2]);

        foreach (range(1, 20) as $ignored) {
            $this->assertSame(3, $this->generate());
        }
    }

    public function test_ignores_codes_of_closed_orders(): void
    {
        $this->range(1, 1);
        Order::factory()->transfer()->paid()->create(['unique_code' => 1]);
        Order::factory()->transfer()->create(['unique_code' => 1, 'status' => OrderStatus::CANCELLED]);

        $this->assertSame(1, $this->generate());
    }

    public function test_reuses_range_when_full(): void
    {
        $this->range(1, 2);
        Order::factory()->transfer()->create(['unique_code' => 1]);
        Order::factory()->transfer()->create(['unique_code' => 2]);

        $this->assertContains($this->generate(), [1, 2]);
    }

    public function test_returns_zero_when_disabled(): void
    {
        SettingService::set('unique_code_enabled', '0');

        $this->assertSame(0, $this->generate());
    }

    public function test_returns_zero_when_midtrans_enabled(): void
    {
        config(['storefront.payment.midtrans' => true]);

        $this->assertSame(0, $this->generate());
    }
}
