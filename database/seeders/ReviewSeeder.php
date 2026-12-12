<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class ReviewSeeder extends Seeder
{
    private const EMAIL_DOMAIN = 'ulasan.test';

    private const BUYERS = 12;

    private const RATINGS = [5, 5, 5, 5, 4, 4, 4, 3, 2];

    private const BODIES = [
        'Alhamdulillah, rasanya segar dan tidak terlalu pahit. Diminum hangat pagi hari enak sekali.',
        'Ramuannya bersih dan wangi rempahnya kuat. Direbus sekali bisa untuk dua hari.',
        'Sudah rutin minum dua minggu bersama suami, badan terasa lebih bugar.',
        'Pengiriman cepat dan kemasannya rapi, takarannya juga jelas.',
        'Awalnya ragu, ternyata rasanya cocok di lidah. Insyaallah lanjut paket berikutnya.',
        'Mak Yuli ramah sekali menjelaskan cara merebusnya. Semoga ikhtiar kami lancar.',
        'Rempahnya masih utuh dan kering, tidak ada yang berjamur. Puas belanja di sini.',
        'Suami awalnya tidak suka jamu, tapi yang ini mau diminum karena tidak getir.',
        'Sudah paket kedua, haid jadi lebih teratur. Terima kasih Mak Yuli.',
        'Harganya sebanding dengan kualitas, isinya banyak untuk sebulan.',
        'Aromanya harum waktu direbus, satu rumah jadi wangi rempah.',
        'Rasanya agak pahit untuk saya, tapi masih bisa diminum dengan sedikit madu.',
        'Barang sampai dalam dua hari, dibungkus rapat dan aman.',
        'Cocok untuk kami yang sedang program hamil, diminum rutin sesuai anjuran.',
        'Pelayanannya cepat tanggap di WhatsApp, dibantu sampai paham cara konsumsinya.',
        'Ini pembelian ketiga kami. Badan terasa hangat dan tidur lebih nyenyak.',
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('ReviewSeeder tidak boleh dijalankan di produksi.');

            return;
        }

        $this->removePreviousSeed();

        $buyers = $this->createBuyers();

        Product::query()->where('is_active', true)->with(['variants', 'images'])->get()
            ->each(fn (Product $product) => $this->seedProduct($product, $buyers));
    }

    private function removePreviousSeed(): void
    {
        User::query()->where('email', 'like', '%@'.self::EMAIL_DOMAIN)->get()->each(function (User $user): void {
            $user->reviews()->get()->each->delete();
            Order::query()->where('user_id', $user->id)->get()->each->delete();
            $user->delete();
        });
    }

    private function createBuyers(): Collection
    {
        return collect(range(1, self::BUYERS))->map(fn (int $number): User => User::factory()->create([
            'name' => fake('id_ID')->name(),
            'email' => 'pembeli'.$number.'@'.self::EMAIL_DOMAIN,
            'role' => UserRole::CUSTOMER,
        ]));
    }

    private function seedProduct(Product $product, Collection $buyers): void
    {
        $count = fake()->numberBetween(0, min(8, $buyers->count()));

        if ($count === 0) {
            return;
        }

        $price = (int) ($product->variants->first()?->price ?? $product->effective_price);
        $bodies = collect(self::BODIES)->shuffle()->values();

        foreach ($buyers->random($count)->values() as $index => $buyer) {
            $reviewedAt = now()->subDays(fake()->numberBetween(1, 120))->setTime(fake()->numberBetween(7, 21), fake()->numberBetween(0, 59));

            $order = Order::factory()->delivered()->create([
                'user_id' => $buyer->id,
                'customer_name' => $buyer->name,
                'customer_email' => $buyer->email,
                'shipping_cost' => 15_000,
                'subtotal' => $price,
                'grand_total' => $price + 15_000,
                'created_at' => $reviewedAt->copy()->subDays(fake()->numberBetween(3, 7)),
                'updated_at' => $reviewedAt->copy()->subDay(),
            ]);

            $order->items()->create([
                'product_id' => $product->id,
                'variant_id' => $product->variants->first()?->id,
                'price' => $price,
                'quantity' => 1,
                'total' => $price,
            ]);

            $review = Review::query()->create([
                'product_id' => $product->id,
                'user_id' => $buyer->id,
                'order_id' => $order->id,
                'rating' => fake()->randomElement(self::RATINGS),
                'body' => $bodies[$index % $bodies->count()],
                'is_visible' => ! fake()->boolean(10),
            ]);

            $review->forceFill(['created_at' => $reviewedAt, 'updated_at' => $reviewedAt])->saveQuietly();

            if (fake()->boolean(30)) {
                $this->attachPhotos($review, $product, fake()->numberBetween(1, Review::MAX_PHOTOS));
            }
        }
    }

    private function attachPhotos(Review $review, Product $product, int $count): void
    {
        $sources = $product->images
            ->filter(fn ($image) => Storage::disk('public')->exists($image->path))
            ->values();

        foreach (range(1, $count) as $position) {
            $source = $sources->isNotEmpty() ? $sources[($position - 1) % $sources->count()] : null;

            $file = $source !== null
                ? new UploadedFile(Storage::disk('public')->path($source->path), basename($source->path), null, null, true)
                : UploadedFile::fake()->image('ulasan-'.$position.'.jpg', 900, 1200);

            $review->images()->create([
                'path' => store_webp($file, 'reviews'),
                'sort_order' => $position,
            ]);
        }
    }
}
