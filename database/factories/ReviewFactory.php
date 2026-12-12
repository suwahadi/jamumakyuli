<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class ReviewFactory extends Factory
{
    protected $model = Review::class;

    public function definition(): array
    {
        return [
            'product_id' => Product::factory()->inStock(),
            'user_id' => User::factory(),
            'order_id' => null,
            'rating' => fake()->numberBetween(1, 5),
            'body' => fake()->randomElement([
                'Rasanya segar dan tidak terlalu pahit, cocok diminum pagi hari.',
                'Pengiriman cepat, ramuannya wangi dan bersih.',
                'Sudah rutin minum dua minggu, badan terasa lebih enak.',
                'Kemasan rapi dan takarannya jelas, mudah direbus sendiri.',
            ]),
            'is_visible' => true,
        ];
    }

    public function hidden(): static
    {
        return $this->state(fn (): array => ['is_visible' => false]);
    }
}
