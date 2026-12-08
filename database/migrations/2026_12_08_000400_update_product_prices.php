<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PRICES = [
        'jamu-paket-promil-ideal-bb-istri-di-bawah-60-kg' => [250000, 260000],
        'jamu-paket-promil-gemoy-bb-istri-di-atas-60-kg' => [250000, 260000],
        'jamu-manjakani' => [90000, 85000],
        'jamu-diet-herbal' => [90000, 85000],
        'jamu-sehat-pria' => [90000, 85000],
        'jamu-jsr' => [90000, 85000],
        'jamu-temulawak' => [70000, 85000],
    ];

    public function up(): void
    {
        foreach (self::PRICES as $slug => [$old, $new]) {
            $this->replacePrice($slug, $old, $new);
        }
    }

    public function down(): void
    {
        foreach (self::PRICES as $slug => [$old, $new]) {
            $this->replacePrice($slug, $new, $old);
        }
    }

    private function replacePrice(string $slug, int $from, int $to): void
    {
        DB::table('products')
            ->where('slug', $slug)
            ->where('original_price', $from)
            ->update(['original_price' => $to, 'updated_at' => now()]);
    }
};
