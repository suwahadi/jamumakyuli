<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TestimonialSortOrderMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate');
        DB::table('testimonials')->delete();
    }

    protected function tearDown(): void
    {
        DB::table('testimonials')->delete();

        parent::tearDown();
    }

    public function test_migration_backfills_sort_order_and_status(): void
    {
        $migration = require database_path('migrations/2026_12_08_000500_add_status_and_sort_order_to_testimonials.php');
        $migration->down();

        try {
            $first = DB::table('testimonials')->insertGetId(['name' => 'Andi', 'rating' => 5, 'content' => 'Satu.', 'created_at' => now(), 'updated_at' => now()]);
            $second = DB::table('testimonials')->insertGetId(['name' => 'Budi', 'rating' => 4, 'content' => 'Dua.', 'created_at' => now(), 'updated_at' => now()]);
        } finally {
            $migration->up();
        }

        $rows = DB::table('testimonials')->orderBy('id')->get();

        $this->assertSame([$first, $second], $rows->pluck('sort_order')->map(fn ($order): int => (int) $order)->all());
        $this->assertSame([1, 1], $rows->pluck('is_active')->map(fn ($active): int => (int) $active)->all());

        $photoOnly = DB::table('testimonials')->insertGetId(['image' => 'testimonials/a.webp', 'created_at' => now(), 'updated_at' => now()]);
        $row = DB::table('testimonials')->find($photoOnly);

        $this->assertNull($row->name);
        $this->assertNull($row->rating);
    }
}
