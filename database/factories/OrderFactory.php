<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Services\ShippingService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        $subtotal = fake()->numberBetween(100000, 1000000);
        $shippingCost = fake()->numberBetween(10000, 50000);

        $courier = fake()->randomElement(['jne', 'jnt']);
        $service = fake()->randomElement(['REG', 'YES', 'EZ', 'BEST', 'OKE']);

        return [
            'uuid' => (string) Str::uuid(),
            'order_number' => 'JMY-'.strtoupper(Str::random(10)),
            'idempotency_key' => (string) Str::uuid(),
            'customer_name' => fake()->name(),
            'customer_email' => fake()->safeEmail(),
            'customer_phone' => fake()->numerify('08##########'),
            'shipping_province_id' => null,
            'shipping_city_id' => null,
            'shipping_district_id' => fake()->numberBetween(10000, 20000),
            'shipping_destination_label' => fake()->city(),
            'shipping_address' => fake()->address(),
            'shipping_courier' => $courier,
            'shipping_courier_name' => ShippingService::COURIERS[$courier],
            'shipping_service' => $service,
            'shipping_service_label' => 'Layanan Reguler',
            'shipping_etd' => fake()->randomElement(['1-2 hari', '2-3 hari']),
            'shipping_cost' => $shippingCost,
            'subtotal' => $subtotal,
            'grand_total' => $subtotal + $shippingCost,
            'status' => OrderStatus::PENDING,
        ];
    }

    public function transfer(): static
    {
        return $this->state(fn (): array => [
            'payment_method' => PaymentMethod::TRANSFER,
        ]);
    }

    public function awaitingVerification(): static
    {
        return $this->transfer()->state(fn (): array => [
            'status' => OrderStatus::AWAITING_VERIFICATION,
            'payment_proof_path' => 'payment-proofs/contoh.webp',
            'payment_proof_uploaded_at' => now(),
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (): array => [
            'status' => OrderStatus::PAID,
            'paid_at' => now(),
        ]);
    }

    public function delivered(): static
    {
        return $this->state(fn (): array => [
            'status' => OrderStatus::DELIVERED,
            'paid_at' => now(),
        ]);
    }
}
